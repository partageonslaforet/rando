<?php
/**
 * Inscription sécurisée.
 * - validation côté serveur
 * - hash du mot de passe
 * - token de vérification stocké uniquement via son empreinte
 * - envoi PHPMailer (MailHog en dev)
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/rate_limit.php';
require_once __DIR__ . '/../../logs/error.log.php';

// Connecte l'utilisateur après une inscription validée par lien claim
// (les claim_token prouve la boîte contact_email). Mêmes clés que login.php.
function claimAutoLogin(int $userId, string $email, string $role = 'user'): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_role'] = $role;
    $_SESSION['user'] = [
        'id' => $userId,
        'email' => $email,
        'role' => $role
    ];
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

if (!is_array($input)) {
    logError('api/auth/register.php', 'Données JSON invalides', ['raw' => $rawInput]);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Données JSON invalides']);
    exit;
}

// CSRF
$csrfToken = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token CSRF invalide']);
    exit;
}

// Rate limiting
if (!checkRateLimit('register', 5, 3600)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => rateLimitMessage('register')]);
    exit;
}

try {
    // Validation
    if (empty($input['email']) || empty($input['password']) || empty($input['name']) || empty($input['password_confirm'])) {
        throw new Exception('Tous les champs sont obligatoires');
    }

    if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Email invalide');
    }

    if (strlen($input['password']) < 8) {
        throw new Exception('Le mot de passe doit contenir au moins 8 caractères');
    }

    if ($input['password'] !== $input['password_confirm']) {
        throw new Exception('Les mots de passe ne correspondent pas');
    }

    $db = getConnection();

    // Lien de revendication : posséder claim_token pour contact_email prouve
    // la boîte mail → compte auto-vérifié + connexion immédiate (pas de mail).
    $claimEventId = null;
    $claimToken = $input['claim_token'] ?? '';
    if (is_string($claimToken) && strlen($claimToken) >= 8 && strlen($claimToken) <= 128) {
        // Mémoriser le claim en cours : si le parcours bascule sur la
        // vérification email classique, verify.php pourra ramener l'utilisateur.
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['pending_claim_token'] = $claimToken;

        $stmt = $db->prepare('SELECT id FROM events WHERE claim_token = ? AND contact_email = ? LIMIT 1');
        $stmt->execute([$claimToken, $input['email']]);
        $claimEventId = $stmt->fetchColumn() ?: null;
        if ($claimEventId) {
            logError('api/auth/register.php', 'Inscription via lien claim (auto-verifiee)', [
                'email' => $input['email'], 'event_id' => $claimEventId,
            ]);
        }
    }

    try {
        $db->beginTransaction();

        // Email déjà utilisé ?
        $stmt = $db->prepare('SELECT id, email_verified, name, role FROM users WHERE email = ?');
        $stmt->execute([$input['email']]);
        $existing = $stmt->fetch();

        if ($existing) {
            if ((int)$existing['email_verified'] === 0) {
                if ($claimEventId !== null) {
                    // Token claim = preuve de la boîte : compte vérifié + connecté
                    $db->prepare('UPDATE users SET email_verified = 1, updated_at = NOW() WHERE id = ?')
                        ->execute([$existing['id']]);
                    $db->commit();
                    claimAutoLogin((int)$existing['id'], $input['email'], $existing['role'] ?? 'user');
                    echo json_encode([
                        'success' => true,
                        'auto_login' => true,
                        'message' => 'Compte vérifié et connecté — la revendication peut continuer.'
                    ]);
                    exit;
                }
                // Le compte existe mais n'est pas vérifié : renvoyer le mail de confirmation
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

                $stmt = $db->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
                $stmt->execute([$existing['id'], $tokenHash, $expiresAt]);
                $db->commit();

                require_once __DIR__ . '/../../includes/mailer.php';
                $mailer = new Mailer();
                $name = !empty($existing['name']) ? $existing['name'] : $input['name'];
                $mailSent = $mailer->sendVerificationEmail($input['email'], $name, $token, $claimToken);
                logError('api/auth/register.php', 'Renvoi mail verification (compte non verifie)', ['sent' => $mailSent, 'email' => $input['email']]);
            } else {
                // Réponse neutre : ne pas révéler l'existence du compte
                $db->rollBack();
                logError('api/auth/register.php', 'Email deja enregistre et verifie', ['email' => $input['email']]);
            }

            echo json_encode([
                'success' => true,
                'message' => 'Si cette adresse email est disponible, un e-mail de confirmation a été envoyé.'
            ]);
            exit;
        }

        $hashedPassword = password_hash($input['password'], PASSWORD_DEFAULT);
        $autoVerified = $claimEventId !== null;

        // Insertion du compte (vérifié d'office si inscription via lien claim)
        $stmt = $db->prepare('
            INSERT INTO users (email, password, name, email_verified, is_active, role, created_at, updated_at)
            VALUES (?, ?, ?, ?, 1, "user", NOW(), NOW())
        ');
        $stmt->execute([$input['email'], $hashedPassword, $input['name'], $autoVerified ? 1 : 0]);
        $userId = (int) $db->lastInsertId();
        logError('api/auth/register.php', 'User cree', ['user_id' => $userId, 'email' => $input['email'], 'auto_verified' => $autoVerified]);

        if ($autoVerified) {
            $db->commit();
            // Notification admin : nouvel utilisateur (best-effort)
            try {
                require_once __DIR__ . '/../../includes/mailer.php';
                $adminTo = defined('CONTACT_TO_EMAIL') ? CONTACT_TO_EMAIL : 'rando@partageonslaforet.be';
                (new Mailer())->sendAdminRegistrationEmail($adminTo, 'user', [
                    'title' => $input['name'],
                    'fields' => [
                        'Nom' => $input['name'],
                        'Email' => $input['email'],
                        'Inscription via lien de revendication' => 'oui',
                    ],
                ]);
            } catch (\Throwable $e) {
                logError('api/auth/register.php', 'Notif admin nouvel utilisateur echouee', ['error' => $e->getMessage(), 'user_id' => $userId]);
            }
            claimAutoLogin($userId, $input['email']);
            echo json_encode([
                'success' => true,
                'auto_login' => true,
                'message' => 'Compte créé et connecté — la revendication peut continuer.'
            ]);
            exit;
        }

        // Jeton brut (connu uniquement du mail)
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

        $stmt = $db->prepare('
            INSERT INTO email_verification_tokens (user_id, token_hash, expires_at)
            VALUES (?, ?, ?)
        ');
        $stmt->execute([$userId, $tokenHash, $expiresAt]);

        $db->commit();

        // Envoi de l'e-mail de confirmation
        require_once __DIR__ . '/../../includes/mailer.php';
        $mailer = new Mailer();
        $mailSent = $mailer->sendVerificationEmail($input['email'], $input['name'], $token, $claimToken);
        logError('api/auth/register.php', 'Resultat envoi mail verification', ['sent' => $mailSent, 'email' => $input['email']]);

        // Notification admin : nouvel utilisateur (best-effort)
        try {
            $adminTo = defined('CONTACT_TO_EMAIL') ? CONTACT_TO_EMAIL : 'rando@partageonslaforet.be';
            $mailer->sendAdminRegistrationEmail($adminTo, 'user', [
                'title' => $input['name'],
                'fields' => [
                    'Nom' => $input['name'],
                    'Email' => $input['email'],
                    'Inscription via lien de revendication' => 'non',
                ],
            ]);
        } catch (\Throwable $e) {
            logError('api/auth/register.php', 'Notif admin nouvel utilisateur echouee', ['error' => $e->getMessage(), 'user_id' => $userId]);
        }

    } catch (PDOException $e) {
        $db->rollBack();
        logError('api/auth/register.php', 'Erreur DB inscription', ['exception' => $e->getMessage()]);
        throw new Exception('Une erreur est survenue lors de l\'inscription');
    }

    // Réponse non violante
    echo json_encode([
        'success' => true,
        'message' => 'Si cette adresse email est valide, un e-mail de confirmation a été envoyé.'
    ]);

} catch (Throwable $e) {
    logError('api/auth/register.php', 'Erreur inscription', ['message' => $e->getMessage()]);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Une erreur est survenue lors de l\'inscription']);
}
