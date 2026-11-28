<?php
/**
 * localisation: api/admin/mailing/send.php
 * Role: Envoie une campagne de publipostage aux contacts mailing_contacts actifs.
 * POST JSON { subject, body, send_to? }
 *   - send_to : adresse(s) libre(s) (string ou tableau, séparables par virgule/espace) —
 *               un email par adresse (placeholders factices), log individuel.
 *   - sinon   : boucle sur tous les contacts status=1, email individuel (To: réel),
 *               placeholders {club} {contact} {lieu} {type}, 0,5 s entre envois.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(300);

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../logs/error.log.php';
require_once __DIR__ . '/../../../includes/mailer.php';
require_once __DIR__ . '/_helpers.php';

requireAdminApi();

try {
    $payload = json_decode(file_get_contents('php://input'), true) ?? [];
    $subject    = trim((string) ($payload['subject'] ?? ''));
    $body       = trim((string) ($payload['body'] ?? ''));
    $sendToRaw  = $payload['send_to'] ?? '';
    $campaignId = (int) ($payload['campaign_id'] ?? 0) ?: null;
    $utmCampaign = $campaignId ? 'campaign_' . $campaignId : 'manual';

    if ($subject === '' || $body === '') {
        sendJsonResponse(false, 'Objet et message requis');
    }

    $mailer = new Mailer();

    // --- Mode envoi unitaire : un seul contact (bouton email de la liste) ---
    $contactId = (int) ($payload['contact_id'] ?? 0);
    if ($contactId > 0) {
        $db = getConnection();
        $stmt = $db->prepare('SELECT club, contact_name, email, lieu, type FROM mailing_contacts WHERE id = ?');
        $stmt->execute([$contactId]);
        $c = $stmt->fetch();
        if (!$c) {
            sendJsonResponse(false, 'Contact introuvable');
        }
        $persSubject = mailingPersonalize($subject, $c);
        $persBody    = mailingPersonalize($body, $c);
        $ok = $mailer->sendHtml(
            $c['email'],
            $persSubject,
            mailingUtmLinks(mailingBuildHtml($persSubject, $persBody), $utmCampaign),
            mailingUtmLinks($persBody, $utmCampaign),
            'mailing_single'
        );
        mailingLogSend($contactId, $c['email'], $persSubject, $ok, $ok ? null : 'sendHtml a renvoyé false', false, $campaignId);
        if (!$ok) {
            sendJsonResponse(false, "Échec de l'envoi vers {$c['email']}");
        }
        if (function_exists('logError')) {
            logError(basename(__FILE__), 'Envoi unitaire mailing', ['to' => $c['email'], 'subject' => $persSubject]);
        }
        sendJsonResponse(true, "Email envoyé à {$c['email']}");
    }

    // --- Envoi à des adresses libres : un email par adresse, logué séparément ---
    $sendTos = [];
    foreach ((array) $sendToRaw as $chunk) {
        foreach (preg_split('/[,\s;]+/', (string) $chunk) ?: [] as $piece) {
            if ($piece !== '') $sendTos[] = $piece;
        }
    }
    $sendTos = array_values(array_unique($sendTos));
    if ($sendTos) {
        $sample      = ['club' => 'Club Exemple', 'contact_name' => 'Jean Dupont', 'lieu' => 'Bellefontaine', 'type' => 'VTT Marche'];
        $persSubject = mailingPersonalize($subject, $sample);
        $persBody    = mailingPersonalize($body, $sample);
        $html        = mailingUtmLinks(mailingBuildHtml($persSubject, $persBody), $utmCampaign);
        $alt         = mailingUtmLinks($persBody, $utmCampaign);

        $ok = 0;
        $failed = 0;
        $results = [];
        $first = true;
        foreach ($sendTos as $addr) {
            if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                $failed++;
                $results[] = ['email' => $addr, 'ok' => false, 'error' => 'Adresse invalide'];
                continue;
            }
            if (!$first) {
                usleep(500000); // 0,5 s entre envois — ménage le serveur SMTP
            }
            $first = false;
            try {
                $sent = $mailer->sendHtml($addr, $persSubject, $html, $alt, 'mailing_manual');
                $err = $sent ? null : 'sendHtml a renvoyé false';
            } catch (Throwable $e) {
                $sent = false;
                $err = $e->getMessage();
            }
            mailingLogSend(null, $addr, $persSubject, $sent, $err, false, $campaignId);
            if ($sent) {
                $ok++;
            } else {
                $failed++;
                if (function_exists('logError')) {
                    logError(basename(__FILE__), 'Échec envoi adresse libre', ['to' => $addr, 'error' => $err]);
                }
            }
            $results[] = ['email' => $addr, 'ok' => (bool) $sent, 'error' => $err];
        }
        sendJsonResponse($ok > 0, "$ok email(s) envoyé(s)" . ($failed ? ", $failed échec(s)" : ''), ['results' => $results]);
    }

    // --- Campagne réelle ---
    $db = getConnection();

    // Source explicite du payload, sinon celle enregistrée sur la campagne
    $source = trim((string) ($payload['source'] ?? ''));
    if ($source === '' && $campaignId) {
        $stc = $db->prepare('SELECT source FROM mailing_campaigns WHERE id = ?');
        $stc->execute([$campaignId]);
        $source = trim((string) ($stc->fetchColumn() ?: ''));
    }

    if ($source === 'cal2027') {
        // Cible calendrier : tout contact dont l'email figure dans calendrier_2027
        // (organisateurs initiale + cal2027 confondus) — exclut les inscrits (users)
        $contacts = $db->query(
            'SELECT mc.id, mc.club, mc.contact_name, mc.email, mc.lieu, mc.type
               FROM mailing_contacts mc
              WHERE mc.status = 1
                AND EXISTS (SELECT 1 FROM calendrier_2027 cal WHERE cal.email = mc.email)
                AND NOT EXISTS (SELECT 1 FROM users u WHERE u.email = mc.email)
              ORDER BY mc.id ASC'
        )->fetchAll();
    } elseif ($source === 'cal2027_new') {
        // « Nouveaux organisateurs » : email dans calendrier_2027
        // JAMAIS contacté (aucun log non-test) — exclut les inscrits (users)
        $contacts = $db->query(
            'SELECT mc.id, mc.club, mc.contact_name, mc.email, mc.lieu, mc.type
               FROM mailing_contacts mc
              WHERE mc.status = 1
                AND EXISTS (SELECT 1 FROM calendrier_2027 cal WHERE cal.email = mc.email)
                AND NOT EXISTS (SELECT 1 FROM mailing_logs l WHERE l.email = mc.email AND l.is_test = 0)
                AND NOT EXISTS (SELECT 1 FROM users u WHERE u.email = mc.email)
              ORDER BY mc.id ASC'
        )->fetchAll();
    } elseif ($source !== '') {
        // Ciblage par provenance — exclut les emails déjà inscrits (users)
        $stmt = $db->prepare(
            'SELECT mc.id, mc.club, mc.contact_name, mc.email, mc.lieu, mc.type
               FROM mailing_contacts mc
              WHERE mc.status = 1 AND mc.source = ?
                AND NOT EXISTS (SELECT 1 FROM users u WHERE u.email = mc.email)
              ORDER BY mc.id ASC'
        );
        $stmt->execute([$source]);
        $contacts = $stmt->fetchAll();
    } else {
        $contacts = $db->query('SELECT id, club, contact_name, email, lieu, type FROM mailing_contacts WHERE status = 1 ORDER BY id ASC')->fetchAll();
    }

    // Sélection explicite du périmètre filtré côté Contacts : quand ids est fourni,
    // les destinataires sont l'intersection de la cible campagne et des contacts
    // cochés dans le filtre actuel (évite les envois aux contacts hors filtre).
    $ids = array_filter(array_map('intval', (array) ($payload['ids'] ?? [])), function ($i) { return $i > 0; });
    if (!empty($ids)) {
        $contacts = array_values(array_filter($contacts, function ($ct) use ($ids) {
            return in_array((int) $ct['id'], $ids, true);
        }));
    }
    if (empty($contacts)) {
        sendJsonResponse(false, $source !== ''
            ? 'Aucun contact abonné pour la cible « ' . $source . ' »'
            : 'Aucun contact abonné');
    }
    if (count($contacts) > 500) {
        sendJsonResponse(false, 'Campagne refusée : plus de 500 destinataires');
    }

    $results = [];
    $sent = 0;
    $failed = 0;
    $first = true;

    foreach ($contacts as $c) {
        if (!$first) {
            usleep(500000); // 0,5 s entre envois — ménage le serveur SMTP
        }
        $first = false;

        $persSubject = mailingPersonalize($subject, $c);
        $persBody    = mailingPersonalize($body, $c);
        $err = null;
        try {
            $ok = $mailer->sendHtml(
                $c['email'],
                $persSubject,
                mailingUtmLinks(mailingBuildHtml($persSubject, $persBody), $utmCampaign),
                mailingUtmLinks($persBody, $utmCampaign),
                'mailing_campaign'
            );
        } catch (Throwable $e) {
            $ok  = false;
            $err = $e->getMessage();
        }
        mailingLogSend((int) $c['id'], $c['email'], $persSubject, $ok, $err, false, $campaignId);

        if ($ok) {
            $sent++;
            $results[] = ['email' => $c['email'], 'ok' => true];
        } else {
            $failed++;
            $results[] = ['email' => $c['email'], 'ok' => false];
            if (function_exists('logError')) {
                logError(basename(__FILE__), 'Échec envoi campagne', ['to' => $c['email'], 'subject' => $persSubject]);
            }
        }
    }

    if (function_exists('logError')) {
        logError(basename(__FILE__), 'Campagne terminée', ['sent' => $sent, 'failed' => $failed, 'subject' => $subject]);
    }
    sendJsonResponse(true, "Campagne terminée : $sent envoyé(s), $failed échec(s)", [
        'sent' => $sent, 'failed' => $failed, 'results' => $results,
    ]);

} catch (Throwable $e) {
    if (function_exists('logError')) {
        logError(basename(__FILE__), 'Erreur campagne mailing', [
            'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()
        ]);
    }
    sendJsonResponse(false, $e->getMessage());
}
