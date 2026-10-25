<?php
/**
 * localisation: api/admin/notifications/subscriber-toggle.php
 * Role: Kill-switch des notifications abonnés (newsletter) — utile pendant les
 *       tests en prod ou la maintenance pour ne pas spammer les abonnés.
 *       La présence de config/subscriber-notifications.off désactive les envois
 *       dans Subscribers::notifyEvent (tous les appels sont couverts).
 * Usage: GET  /api/admin/notifications/subscriber-toggle.php        → { enabled: bool }
 *        POST /api/admin/notifications/subscriber-toggle.php        → { enabled: bool } (JSON body)
 * Dépendances: includes/config.php (PDO), logs/error.log.php
 * Sécurité: admin uniquement ; chaque bascule est journalisée.
 */

header('Content-Type: application/json');
ob_start(); // capture tout output parasite qui casserait le JSON
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../logs/error.log.php';

// Réponse JSON propre : purge le buffer et log le bruit capturé pour diagnostic
function respond(array $payload, int $code = 200): void {
    $stray = ob_get_clean();
    if ($stray !== '' && $stray !== false && function_exists('logError')) {
        logError('api/admin/notifications/subscriber-toggle.php', 'Output parasite capturé', [
            'len' => strlen($stray),
            'sample' => substr($stray, 0, 200),
        ]);
    }
    http_response_code($code);
    echo json_encode($payload);
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    respond(['success' => false, 'message' => 'Non autorisé'], 401);
}

$flagFile = dirname(__DIR__, 3) . '/config/subscriber-notifications.off';

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Check admin
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || $user['role'] !== 'admin') {
        respond(['success' => false, 'message' => 'Accès refusé'], 403);
    }

    $enabled = !file_exists($flagFile);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        respond(['success' => true, 'enabled' => $enabled]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(['success' => false, 'message' => 'Méthode non supportée'], 405);
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $wantEnabled = !empty($data['enabled']);

    if ($wantEnabled === $enabled) {
        respond(['success' => true, 'enabled' => $enabled, 'changed' => false]);
    }

    if ($wantEnabled) {
        // Réactiver : supprimer le flag
        if (!unlink($flagFile)) {
            throw new RuntimeException('Impossible de supprimer ' . $flagFile);
        }
    } else {
        // Désactiver : créer le flag (on trace qui a coupé et quand)
        $content = date('c') . ' user_id=' . (int)$_SESSION['user_id'] . "\n";
        if (file_put_contents($flagFile, $content) === false) {
            throw new RuntimeException('Impossible de créer ' . $flagFile);
        }
    }

    logError('api/admin/notifications/subscriber-toggle.php', 'Kill-switch notifications abonnés', [
        'enabled' => $wantEnabled,
        'by_user_id' => $_SESSION['user_id'],
    ]);

    respond([
        'success' => true,
        'enabled' => $wantEnabled,
        'changed' => true,
        'message' => $wantEnabled
            ? 'Notifications abonnés réactivées'
            : 'Notifications abonnés désactivées — les abonnés ne recevront plus d\'email',
    ]);
} catch (Throwable $e) {
    logError('api/admin/notifications/subscriber-toggle.php', 'Erreur kill-switch', [
        'error' => $e->getMessage(),
    ]);
    respond(['success' => false, 'message' => 'Erreur serveur : ' . $e->getMessage()], 500);
}
