<?php
/**
 * Helpers partagés des endpoints mailing (admin).
 * Réponse JSON + garde admin.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Envoie une réponse JSON et termine la requête (avec log centralisé). */
function sendJsonResponse(bool $success, string $message, ?array $data = null) {
    header('Content-Type: application/json');
    $response = ['success' => $success, 'message' => $message];
    if ($data !== null) {
        $response['data'] = $data;
    }
    if (function_exists('logError')) {
        logError(basename($_SERVER['SCRIPT_NAME'] ?? __FILE__), $message, ['success' => $success, 'payload' => $data]);
    }
    echo json_encode($response);
    exit;
}

/** Vérifie que l'utilisateur connecté est admin, sinon réponse 403 JSON. */
function requireAdminApi() {
    $role = $_SESSION['user_role'] ?? ($_SESSION['user']['role'] ?? null);
    if ($role !== 'admin') {
        if (function_exists('logError')) {
            logError(basename($_SERVER['SCRIPT_NAME'] ?? __FILE__), "Tentative d'accès non autorisé", ['role' => $role]);
        }
        sendJsonResponse(false, 'Accès non autorisé');
    }
}

/** Remplace les placeholders {club} {contact} {lieu} {type} dans un texte. */
function mailingPersonalize(string $text, array $contact): string {
    $eventDate = '';
    if (!empty($contact['event_date'])) {
        $ts = strtotime((string) $contact['event_date']);
        $eventDate = $ts ? date('d/m/Y', $ts) : (string) $contact['event_date'];
    }
    return strtr($text, [
        '{club}'       => $contact['club'] ?? '',
        '{contact}'    => $contact['contact_name'] ?? '',
        '{lieu}'       => $contact['lieu'] ?? '',
        '{type}'       => $contact['type'] ?? '',
        '{event_date}' => $eventDate,
    ]);
}

/** Historise un envoi dans mailing_logs (silencieux si la table manque). */
function mailingLogSend(?int $contactId, string $email, string $subject, bool $ok, ?string $error = null, bool $isTest = false, ?int $campaignId = null): void {
    try {
        $db = getConnection();
        $db->prepare('INSERT INTO mailing_logs (campaign_id, contact_id, email, subject, status, error, is_test) VALUES (?, ?, ?, ?, ?, ?, ?)')
           ->execute([$campaignId, $contactId, $email, mb_substr($subject, 0, 255), $ok ? 'ok' : 'error', $error, $isTest ? 1 : 0]);
    } catch (Throwable $e) {
        if (function_exists('logError')) {
            logError('mailing/_helpers.php', 'Échec écriture mailing_logs', ['error' => $e->getMessage()]);
        }
    }
}

/**
 * Ajoute les paramètres UTM à toutes les URLs du domaine présentes dans $content
 * (attributs href et URLs en texte brut). Idempotent : les URLs déjà marquées utm_* sont ignorées.
 */
function mailingUtmLinks(string $content, string $campaign): string {
    $appHost = defined('APP_URL') ? (parse_url(APP_URL, PHP_URL_HOST) ?: '') : '';
    // Couvre toujours le domaine canonique (les mails le citent même en local) + le host APP_URL s'il diffère.
    $hosts = ['partageonslaforet.be'];
    $bare = preg_replace('/^www\./', '', $appHost);
    if ($bare !== '' && !in_array($bare, $hosts, true)) {
        $hosts[] = $bare;
    }
    $hostsRx = '(?:[a-z0-9-]+\.)*(?:' . implode('|', array_map(fn($h) => preg_quote($h, '/'), $hosts)) . ')';

    // (?<!>)        → ignore l'URL visible d'un lien <a href="..">URL</a> (sinon les utm_* s'afficheraient)
    // (?<!src="...)  → ignore les images du gabarit (logo)
    return preg_replace_callback(
        '#(?<!>)(?<!src=")(?<!src=\')https?://' . $hostsRx . '[^\s<>"\']*#i',
        function (array $m) use ($campaign) {
            $url = $m[0];
            // Ponctuation terminale collée à une URL en texte brut (.,;:!?) — ne fait pas partie du lien
            $trail = '';
            while (preg_match('/[.,;:!?\)\]]$/', $url)) {
                $trail = substr($url, -1) . $trail;
                $url   = substr($url, 0, -1);
            }
            if (strpos($url, 'utm_') !== false) {
                return $m[0]; // déjà tracée
            }
            if (strpos($url, '?') === false) {
                $sep = '?';
            } else {
                $sep = strpos($url, '&amp;') !== false ? '&amp;' : '&';
            }
            return $url . $sep
                . 'utm_source=mailing&utm_medium=email&utm_campaign=' . rawurlencode($campaign)
                . $trail;
        },
        $content
    ) ?? $content;
}

/** Rend le corps de l'email dans le layout charté du site (templates/emails/). */
function mailingBuildHtml(string $subject, string $persBody): string {
    $h = htmlspecialchars($persBody);
    // URLs complètes du domaine → liens cliquables (conserve chemin + query/UTM)
    $h = preg_replace(
        '#https?://[a-z0-9.-]*partageonslaforet\.be[^\s<]*#i',
        '<a href="$0">$0</a>',
        $h
    );
    // Sous-domaine rando nu (sans protocole, hors des <a> déjà produits) → page d'accueil du site
    $h = preg_replace(
        '/(?<!["\/.])\brando\.partageonslaforet\.be\b/i',
        '<a href="https://rando.partageonslaforet.be">rando.partageonslaforet.be</a>',
        $h
    );
    // Domaine parent nu → site Partageons la Forêt
    $h = preg_replace(
        '/(?<!["\/.a-z0-9-])(?:www\.)?partageonslaforet\.be\b/i',
        '<a href="https://partageonslaforet.be/websim.php">$0</a>',
        $h
    );
    $vars = [
        'headerTitle' => $subject,
        'bodyHtml'    => nl2br($h),
    ];
    ob_start();
    extract($vars, EXTR_SKIP);
    include __DIR__ . '/../../../templates/emails/mailing_campaign.php';
    return (string) ob_get_clean();
}
