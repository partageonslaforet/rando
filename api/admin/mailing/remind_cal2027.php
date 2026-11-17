<?php
/**
 * localisation: api/admin/mailing/remind_cal2027.php
 * Role: Envoie un rappel aux organisateurs ~30 jours avant leur événement.
 *
 * Trois usages :
 *   - POST admin : {ids:[...], campaign_id} — envoi manuel depuis le dashboard,
 *     sélection humaine des événements ; objet et corps repris de la campagne
 *   - CLI (cron o2switch) : php api/admin/mailing/remind_cal2027.php [jours] [dry]
 *       ex. php .../remind_cal2027.php 30      → rappels pour les événements ≤ J+30
 *           php .../remind_cal2027.php 30 dry  → simulation (aucun envoi)
 *   - HTTP admin : GET ?days=30&dry=1 depuis une session admin.
 *
 * Sélection : calendrier_2027 où email non vide, event_date entre aujourd'hui
 * et aujourd'hui+days, reminder_sent_at IS NULL. La fenêtre (plutôt qu'une date
 * exacte) tolère un jour de cron manqué ; reminder_sent_at évite les doublons.
 */

$isCli = PHP_SAPI === 'cli';

error_reporting(E_ALL);
ini_set('display_errors', $isCli ? '1' : '0');
set_time_limit(300);

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../logs/error.log.php';
require_once __DIR__ . '/../../../includes/mailer.php';
require_once __DIR__ . '/_helpers.php';

if (!$isCli) {
    requireAdminApi();
}

// --- Paramètres ---
// Mode POST : {ids:[...], subject?, body?} → rappels aux événements choisis manuellement
$isPost = !$isCli && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$postPayload = [];
$postIds = [];
if ($isPost) {
    $postPayload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    $postIds = array_values(array_unique(array_filter(array_map('intval', $postPayload['ids'] ?? []), fn($v) => $v > 0)));
    if (empty($postIds)) {
        sendJsonResponse(false, 'Aucun événement sélectionné');
    }
}

if ($isPost) {
    $days = 0;
    $dry  = false;
    $out  = null;
} elseif ($isCli) {
    $days = max(1, (int) ($argv[1] ?? 42));
    $dry  = in_array('dry', $argv ?? [], true);
    $out  = fn($msg) => print($msg . "\n");
} else {
    $days = max(1, min(90, (int) ($_GET['days'] ?? 42)));
    $dry  = ($_GET['dry'] ?? '') === '1';
    $out  = null;
}

// --- Message par défaut (placeholders {club} {contact} {lieu} {type} {event_date}) ---
$subject = 'Rappel : votre événement du {event_date} à {lieu}';
$body = "Bonjour {contact},\n\n"
    . "Votre événement organisé par {club} ({type}) à {lieu} aura lieu dans un mois, le {event_date}.\n\n"
    . "Il figure déjà sur rando.partageonslaforet.be — vous pouvez compléter sa fiche "
    . "(affiche, tracé GPX, horaires) en créant un compte gratuit :\n"
    . "https://rando.partageonslaforet.be\n\n"
    . "Sportivement,\nL'équipe Partageons la Forêt\n\n"
    . "---\nVous ne souhaitez plus recevoir nos communications ? Répondez simplement « STOP ».";

try {
    $db = getConnection();
    if ($isPost) {
        // Sélection manuelle : objet + message repris de la campagne choisie
        $cid = (int) ($postPayload['campaign_id'] ?? 0);
        if ($cid <= 0) {
            sendJsonResponse(false, 'Choisis une campagne');
        }
        $stc = $db->prepare('SELECT subject, body FROM mailing_campaigns WHERE id = ?');
        $stc->execute([$cid]);
        $camp = $stc->fetch();
        if (!$camp) {
            sendJsonResponse(false, 'Campagne introuvable');
        }
        $subject = (string) $camp['subject'];
        $body    = (string) $camp['body'];

        $ph = implode(',', array_fill(0, count($postIds), '?'));
        $stmt = $db->prepare(
            "SELECT id, club, responsable AS contact_name, email, lieu, type, event_date
               FROM calendrier_2027
              WHERE email IS NOT NULL AND email != ''
                AND id IN ($ph)
              ORDER BY event_date ASC"
        );
        $stmt->execute($postIds);
    } else {
        $stmt = $db->prepare(
            'SELECT id, club, responsable AS contact_name, email, lieu, type, event_date
               FROM calendrier_2027
              WHERE email IS NOT NULL AND email != \'\'
                AND reminder_sent_at IS NULL
                AND event_date BETWEEN CURDATE() AND CURDATE() + INTERVAL ? DAY
              ORDER BY event_date ASC'
        );
        $stmt->execute([$days]);
    }
    $events = $stmt->fetchAll();

    if ($isCli) {
        $out(count($events) . ' événement(s) à rappeler (fenêtre J+' . $days . ($dry ? ', DRY' : '') . ')');
    }

    $sent = 0;
    $failed = 0;
    $results = [];
    $mailer = $dry ? null : new Mailer();
    $mark = $db->prepare('UPDATE calendrier_2027 SET reminder_sent_at = NOW() WHERE id = ?');

    foreach ($events as $ev) {
        $persSubject = mailingPersonalize($subject, $ev);
        $persBody    = mailingPersonalize($body, $ev);

        if ($dry) {
            $results[] = ['id' => (int) $ev['id'], 'email' => $ev['email'], 'event_date' => $ev['event_date'], 'ok' => null];
            if ($isCli) $out('[dry] ' . $ev['email'] . ' — ' . $ev['event_date'] . ' — ' . $ev['club']);
            continue;
        }

        $err = null;
        try {
            $ok = $mailer->sendHtml(
                $ev['email'],
                $persSubject,
                mailingUtmLinks(mailingBuildHtml($persSubject, $persBody), 'cal2027_reminder'),
                mailingUtmLinks($persBody, 'cal2027_reminder'),
                'mailing_campaign'
            );
        } catch (Throwable $e) {
            $ok  = false;
            $err = $e->getMessage();
        }

        if ($ok) {
            $mark->execute([(int) $ev['id']]);
            $sent++;
        } else {
            $failed++;
        }
        mailingLogSend(null, $ev['email'], $persSubject, $ok, $ok ? null : ($err ?: 'sendHtml a renvoyé false'), false, null);
        $results[] = ['id' => (int) $ev['id'], 'email' => $ev['email'], 'event_date' => $ev['event_date'], 'ok' => $ok];
        if ($isCli) $out(($ok ? '[ok] ' : '[KO] ') . $ev['email'] . ' — ' . $ev['event_date']);
        usleep(500000); // 0,5 s entre envois
    }

    if ($isCli) {
        $out("Terminé : $sent envoyé(s), $failed échec(s).");
        exit(0);
    }
    sendJsonResponse(true, ($dry ? '[DRY] ' : '') . "$sent rappel(s) envoyé(s), $failed échec(s)", ['results' => $results]);
} catch (Throwable $e) {
    if (function_exists('logError')) {
        logError(basename(__FILE__), 'Erreur rappels calendrier 2027', ['error' => $e->getMessage()]);
    }
    if ($isCli) {
        fwrite(STDERR, 'ERREUR : ' . $e->getMessage() . "\n");
        exit(1);
    }
    sendJsonResponse(false, $e->getMessage());
}
