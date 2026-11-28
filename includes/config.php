<?php
/**
 * Chargement de la configuration, des constantes de chemin et de l'environnement.
 */
// Définition des chemins
define('ROOT_PATH', dirname(__DIR__));
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('CONFIG_PATH', ROOT_PATH . '/config');

// Détection de l'environnement
$isProduction = strpos($_SERVER['HTTP_HOST'] ?? '', 'partageonslaforet.be') !== false;

// Chargement des classes et fonctions
require_once CONFIG_PATH . '/database.php';
// Charger d'abord une éventuelle surcharge locale, puis la config globale mail
if (file_exists(CONFIG_PATH . '/mail.local.php')) {
    require_once CONFIG_PATH . '/mail.local.php';
}
require_once CONFIG_PATH . '/mail.php';  // Ajout de la configuration mail
require_once INCLUDES_PATH . '/functions.php';

// Configuration du fuseau horaire
date_default_timezone_set('Europe/Brussels');

// Fonctions de formatage
/**
 * @param mixed $date Date ou datetime SQL (ex. '2026-11-28')
 * @return string Date formatée d/m/Y
 */
function formatDate($date) {
    return date('d/m/Y', strtotime($date));
}

/**
 * @param mixed $datetime Datetime SQL (ex. '2026-11-28 14:30:00')
 * @return string Datetime formatée d/m/Y H:i
 */
function formatDateTime($datetime) {
    return date('d/m/Y H:i', strtotime($datetime));
}

/**
 * @param mixed $input Texte à assainir
 * @return string Texte sans balises, entités échappées
 */
function sanitize($input) {
    return htmlspecialchars(strip_tags($input), ENT_QUOTES, 'UTF-8');
}

// Flag debug pour le domaine abonnements (activable via ENV DEBUG_SUBSCRIBERS=1)
if (!defined('DEBUG_SUBSCRIBERS')) {
    $envDebug = getenv('DEBUG_SUBSCRIBERS');
    $debug = false;
    if ($envDebug !== false) {
        $debug = filter_var($envDebug, FILTER_VALIDATE_BOOL) || $envDebug === '1';
    }
    define('DEBUG_SUBSCRIBERS', $debug);
}
