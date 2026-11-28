<?php
header('Content-Type: text/plain; charset=utf-8');
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/src/Services/EventDisplayBuilder.php';

// 1) Le code exécuté est-il la nouvelle version ?
echo "fetchOrganizer connue : " . (method_exists('EventDisplayBuilder', 'fetchOrganizer') ? 'OUI' : 'NON') . "\n";
echo "sanitizeExternalUrl connue : " . (function_exists('sanitizeExternalUrl') ? 'OUI' : 'NON') . "\n";

// 2) OpCache actif ?
if (function_exists('opcache_get_status')) {
    $s = opcache_get_status(false);
    echo "opcache : " . ($s ? 'ACTIF' : 'inactif') . "\n";
} else {
    echo "opcache : absent\n";
}

// 3) Le builder renvoie-t-il le bon organisateur pour le draft 131 ?
$db = getConnection();
$uid = $db->query("SELECT user_id FROM draft_events WHERE id = 131")->fetchColumn();
$ev = (new EventDisplayBuilder($db))->build('draft', 131, $uid);
echo "organizer : " . ($ev['organizer']['name'] ?? 'null') . "\n";
echo "info_url  : " . var_export($ev['info_url'] ?? null, true) . "\n";