<?php
/**
 * localisation: api/cron/subscriber_verify_reminder.php
 * Role: Renvoie l'email d'activation aux abonnés non vérifiés depuis plus de 3 h
 *       (une seule fois — verify_reminder_sent_at posé après envoi).
 * Accès: CLI (tâche cron serveur) ou web avec ?key=CRON_SECRET.
 *        Chaque envoi est enregistré dans sent_emails (type subscriber_verify_reminder).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(300);

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
}

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../logs/error.log.php';
require_once __DIR__ . '/../../includes/mailer.php';

// Accès web : clé obligatoire
if (!$isCli) {
    $key = (string) ($_GET['key'] ?? '');
    if (!defined('CRON_SECRET') || CRON_SECRET === '' || !hash_equals((string) CRON_SECRET, $key)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Accès refusé']);
        exit;
    }
}

function reminderRespond($isCli, $payload) {
    if ($isCli) {
        echo ($payload['message'] ?? 'cron terminé') . PHP_EOL;
    } else {
        echo json_encode($payload);
    }
    exit;
}

try {
    $pdo = getConnection();

    // Abonnés éligibles : non vérifiés, actifs, jamais rappelés, inscription/maj > 3 h
    $stmt = $pdo->query(
        "SELECT id, email, verification_token
         FROM event_subscribers
         WHERE verified_at IS NULL
           AND is_active = 1
           AND verify_reminder_sent_at IS NULL
           AND verification_token IS NOT NULL
           AND updated_at <= NOW() - INTERVAL 3 HOUR
         ORDER BY updated_at ASC
         LIMIT 100"
    );
    $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($pending)) {
        logError(basename(__FILE__), 'Cron rappel vérification : aucun éligible', []);
        reminderRespond($isCli, ['success' => true, 'message' => 'Aucun abonné à rappeler', 'data' => ['results' => []]]);
    }

    $baseUrl = defined('APP_URL') ? rtrim(APP_URL, '/')
        : 'https://' . ($_SERVER['HTTP_HOST'] ?? 'rando.partageonslaforet.be');
    $markStmt = $pdo->prepare('UPDATE event_subscribers SET verify_reminder_sent_at = NOW() WHERE id = ?');

    $sent = 0;
    $failed = 0;
    $results = [];
    $first = true;

    foreach ($pending as $sub) {
        if (!$first) {
            usleep(500000); // 0,5 s entre envois — ménage le serveur SMTP
        }
        $first = false;

        $reminderMode = true;
        $email = $sub['email'];
        $verificationUrl = $baseUrl . '/api/subscribers/verify.php?token=' . urlencode($sub['verification_token']);

        ob_start();
        include ROOT_PATH . '/templates/emails/subscriber-verification.php';
        $emailBody = ob_get_clean();

        $ok = false;
        $err = null;
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer();
            $mail->isSMTP();
            $mail->Host = MAIL_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = MAIL_USERNAME;
            $mail->Password = MAIL_PASSWORD;
            $mail->SMTPSecure = MAIL_ENCRYPTION;
            $mail->Port = MAIL_PORT;
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';

            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($email);
            $mail->Subject = 'Activez vos notifications — Partageons la forêt';
            $mail->isHTML(true);
            $mail->msgHTML($emailBody);
            $mail->AltBody = "Bonjour,\n\nVotre abonnement aux notifications n'est pas encore actif.\n"
                . "Activez-le en ouvrant ce lien :\n" . $verificationUrl . "\n\n"
                . "Si vous n'êtes pas à l'origine de cette demande, ignorez cet email.";

            $ok = $mail->send();
            $err = $ok ? null : $mail->ErrorInfo;
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }

        Mailer::recordSentEmail($email, 'Activez vos notifications — Partageons la forêt', $emailBody, 'subscriber_verify_reminder', $ok, $err);

        if ($ok) {
            $markStmt->execute([$sub['id']]);
            $sent++;
        } else {
            $failed++;
            logError(basename(__FILE__), 'Échec envoi rappel vérification', ['to' => $email, 'error' => $err]);
        }
        $results[] = ['email' => $email, 'ok' => (bool) $ok, 'error' => $err];
    }

    $summary = "Rappels vérification : $sent envoyé(s), $failed échec(s), " . count($pending) . ' éligible(s)';
    logError(basename(__FILE__), 'Cron rappel vérification terminé', [
        'eligibles' => count($pending), 'sent' => $sent, 'failed' => $failed,
    ]);
    reminderRespond($isCli, ['success' => true, 'message' => $summary, 'data' => ['results' => $results]]);

} catch (Throwable $e) {
    logError(basename(__FILE__), 'Erreur cron rappel vérification', ['error' => $e->getMessage()]);
    if (!$isCli) {
        http_response_code(500);
    }
    reminderRespond($isCli, ['success' => false, 'message' => 'Erreur serveur']);
}
