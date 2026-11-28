<?php
/**
 * Bascule le flag "géré sur le site officiel de l'organisateur" (admin).
 * Persiste events.externally_managed sans toucher au statut de l'événement,
 * donc sans notification ni e-mail. Utilisé par la carte "Actions
 * administrateur" de pages/admin/view_event.php.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../logs/error.log.php';
requireLogin();

// Vérifier que l'utilisateur est admin
if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé']);
    exit();
}

// Récupérer et valider les données
$data = json_decode(file_get_contents('php://input'), true);

$eventId = filter_var($data['event_id'] ?? null, FILTER_VALIDATE_INT);
if (!$eventId || !isset($data['externally_managed'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Données manquantes ou invalides']);
    exit();
}

$flag = !empty($data['externally_managed']) ? 1 : 0;

try {
    require_once __DIR__ . '/../../../config/database.php';
    $db = getConnection();

    // Vérifier si l'événement existe
    $checkStmt = $db->prepare('SELECT id FROM events WHERE id = ?');
    $checkStmt->execute([$eventId]);
    if (!$checkStmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Événement non trouvé']);
        exit();
    }

    $stmt = $db->prepare('UPDATE events SET externally_managed = ? WHERE id = ?');
    $stmt->execute([$flag, $eventId]);

    if (function_exists('logError')) {
        logError('api/admin/events/toggle_external.php', 'Flag externe mis à jour', [
            'event_id' => $eventId,
            'externally_managed' => $flag,
        ]);
    }

    echo json_encode(['success' => true, 'externally_managed' => $flag]);

} catch (Exception $e) {
    error_log('Erreur toggle_external.php: ' . $e->getMessage());
    if (function_exists('logError')) {
        logError('api/admin/events/toggle_external.php', 'Erreur bascule flag externe', [
            'event_id' => $eventId,
            'exception' => $e->getMessage(),
        ]);
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Une erreur est survenue']);
}
