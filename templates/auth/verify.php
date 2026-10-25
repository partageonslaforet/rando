<?php
/**
 * localisation: templates/auth/verify.php
 * Role: Authentification : Verify
 * Usage: Page de verification du compte
 * Dépendances: Aucune
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/flash_messages.php';
require_once __DIR__ . '/../../logs/error.log.php';

initSession();

try {
    if (empty($_GET['token']) || empty($_GET['email'])) {
        addFlashMessage('error', 'Lien de vérification incomplet.');
        header('Location: /?login=required');
        exit();
    }

    $db = getConnection();
    $tokenHash = hash('sha256', $_GET['token']);

    $stmt = $db->prepare('
        SELECT u.id, u.email, u.name, u.role
        FROM users u
        JOIN email_verification_tokens t ON u.id = t.user_id
        WHERE u.email = ?
          AND t.token_hash = ?
          AND t.expires_at > NOW()
          AND t.used_at IS NULL
          AND u.email_verified = 0
        ORDER BY t.created_at DESC
        LIMIT 1
    ');
    $stmt->execute([$_GET['email'], $tokenHash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        addFlashMessage('error', 'Lien de vérification invalide, expiré ou déjà utilisé.');
        header('Location: /?login=required');
        exit();
    }

    $db->beginTransaction();

    // Activer le compte
    $stmt = $db->prepare('UPDATE users SET email_verified = 1, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$row['id']]);

    // Invalider le jeton utilisé
    $stmt = $db->prepare('UPDATE email_verification_tokens SET used_at = NOW() WHERE token_hash = ?');
    $stmt->execute([$tokenHash]);

    // Invalider les anciens jetons non utilisés de cet utilisateur
    $stmt = $db->prepare('UPDATE email_verification_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
    $stmt->execute([$row['id']]);

    $db->commit();

    // Connexion automatique après vérification et redirection vers le profil
    // (mêmes clés que login.php / claimAutoLogin pour cohérence avec check-auth et les helpers)
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['user_email'] = $row['email'];
    $_SESSION['user_role'] = $row['role'];
    $_SESSION['user_name'] = $row['name'];
    $_SESSION['user'] = [
        'id'    => (int) $row['id'],
        'email' => $row['email'],
        'role'  => $row['role'],
    ];

    // Reprendre une revendication en cours : token dans l'URL du mail
    // (marche sur un autre appareil) ou en session (même navigateur).
    $pendingClaim = '';
    if (preg_match('/^[a-f0-9]{64}$/', $_GET['claim'] ?? '')) {
        $pendingClaim = $_GET['claim'];
    } elseif (preg_match('/^[a-f0-9]{64}$/', $_SESSION['pending_claim_token'] ?? '')) {
        $pendingClaim = $_SESSION['pending_claim_token'];
    }
    unset($_SESSION['pending_claim_token']);

    if ($pendingClaim !== '') {
        addFlashMessage('success', 'Compte vérifié ! Finalisez la revendication.');
        header('Location: /pages/claim-event.php?token=' . urlencode($pendingClaim));
        exit();
    }

    addFlashMessage('success', 'Votre compte a été vérifié avec succès !');
    header('Location: /pages/user/profile.php');
    exit();

} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    logError('templates/auth/verify.php', 'Erreur de vérification', ['exception' => $e->getMessage()]);
    addFlashMessage('error', 'Une erreur est survenue lors de la vérification de votre compte.');
    header('Location: /?login=required');
    exit();
}
