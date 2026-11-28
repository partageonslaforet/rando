<?php
/**
 * Réparation ponctuelle : déplace les GPX référencés en /uploads/gpx/temp/
 * vers /uploads/gpx/ et réécrit les références dans event_parcours et
 * draft_parcours (les deux tables partagent les mêmes fichiers).
 *
 * Usage navigateur (admin connecté) : /api/admin/repair_gpx_temp.php
 * Usage CLI (sans session)          : php api/admin/repair_gpx_temp.php
 *
 * À supprimer après exécution.
 */

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../src/Services/Storage.php';
require_once __DIR__ . '/../../logs/error.log.php';

$isCli = php_sapi_name() === 'cli';

if (!$isCli) {
    header('Content-Type: application/json');
    session_start();
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Non autorisé']);
        exit();
    }
}

$pdo = new PDO(
    "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

if (!$isCli) {
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Accès refusé']);
        exit();
    }
}

$report = ['moved' => [], 'ref_fixed' => [], 'missing' => [], 'errors' => []];

// event_parcours d'abord : en cas de référence partagée, le fichier est
// déplacé une fois puis les lignes suivantes ne corrigent que la ref.
foreach (['event_parcours', 'draft_parcours'] as $table) {
    $rows = $pdo->query(
        "SELECT id, event_id, gpx_file FROM {$table} WHERE gpx_file LIKE '%/temp/%'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $basename = basename((string)$row['gpx_file']);
        $srcPath  = Storage::getStoragePath('gpx', 'temp/' . $basename);
        $dstPath  = Storage::getStoragePath('gpx', $basename);
        $newUrl   = Storage::getPublicUrl('gpx', $basename);
        $label    = "{$table}#{$row['id']} (event {$row['event_id']}) {$basename}";

        if (is_file($srcPath)) {
            Storage::ensureDirectoryExists(dirname($dstPath));
            if (rename($srcPath, $dstPath)) {
                $pdo->prepare("UPDATE {$table} SET gpx_file = ? WHERE id = ?")
                    ->execute([$newUrl, $row['id']]);
                $report['moved'][] = $label;
            } else {
                $report['errors'][] = "$label — rename échoué";
                logError('api/admin/repair_gpx_temp.php', 'rename échoué', [
                    'table' => $table, 'id' => $row['id'], 'file' => $basename
                ]);
            }
        } elseif (is_file($dstPath)) {
            // Fichier déjà à la racine : corriger seulement la référence
            $pdo->prepare("UPDATE {$table} SET gpx_file = ? WHERE id = ?")
                ->execute([$newUrl, $row['id']]);
            $report['ref_fixed'][] = $label;
        } else {
            // Fichier perdu : référence conservée, signalée pour décision manuelle
            $report['missing'][] = $label;
            logError('api/admin/repair_gpx_temp.php', 'GPX introuvable, référence conservée', [
                'table' => $table, 'id' => $row['id'], 'file' => $basename
            ]);
        }
    }
}

$summary = [
    'success'   => true,
    'moved'     => count($report['moved']),
    'ref_fixed' => count($report['ref_fixed']),
    'missing'   => count($report['missing']),
    'errors'    => count($report['errors']),
];

if ($isCli) {
    echo "Réparation GPX temp → racine\n";
    echo "  Déplacés           : {$summary['moved']}\n";
    echo "  Refs corrigées     : {$summary['ref_fixed']}\n";
    echo "  Fichiers manquants : {$summary['missing']}\n";
    echo "  Erreurs            : {$summary['errors']}\n";
    foreach (['missing', 'errors'] as $k) {
        foreach ($report[$k] as $line) {
            echo "  ! $line\n";
        }
    }
} else {
    echo json_encode(['success' => true, 'summary' => $summary, 'detail' => $report]);
}
