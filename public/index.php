<?php
/**
 * Point d'entrée web unique.
 * Document-root Apache/MAMP : dossier public/.
 * Ce fichier sert temporairement de routeur pour php -S et délègue
 * aux scripts PHP existants hors du document-root.
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Servir directement les fichiers statiques (css, js, images, etc.)
$publicFile = __DIR__ . '/' . ltrim($uri, '/');
if (is_file($publicFile)) {
    return false;
}

// Routes autorisées hors du public/ : API, pages, templates d'événements/auth
$allowedPrefixes = ['/api/', '/pages/', '/templates/events/', '/templates/auth/', '/templates/modals/'];
$isRoutable = false;
foreach ($allowedPrefixes as $prefix) {
    if (strpos($uri, $prefix) === 0) {
        $isRoutable = true;
        break;
    }
}

if ($isRoutable) {
    // Anti-traversal : refuse « .. » dans l'URI, puis vérifie que le chemin
    // résolu reste confiné à la racine du projet (double protection LFI).
    $rootReal = realpath(__DIR__ . '/..');
    $targetReal = ($rootReal !== false && strpos($uri, '..') === false)
        ? realpath(__DIR__ . '/..' . $uri)
        : false;
    if ($targetReal !== false && is_file($targetReal)
        && strpos($targetReal, $rootReal . DIRECTORY_SEPARATOR) === 0) {
        require_once $targetReal;
    } else {
        http_response_code(404);
        if (strpos($uri, '/api/') === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Endpoint non trouvé']);
        } else {
            echo 'Page non trouvée';
        }
    }
} else {
    require_once __DIR__ . '/../index.php';
}
