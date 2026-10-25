<?php
/**
 * localisation: pages/mentions-legales.php
 * Role: Mentions légales — éditeur du site, hébergeur, propriété intellectuelle.
 * Usage: GET /pages/mentions-legales.php
 * Dépendances: includes/config.php, templates/components/header|footer.
 */

$rootPath = realpath(__DIR__ . '/..');
require_once $rootPath . '/includes/config.php';
require_once $rootPath . '/logs/error.log.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$pageTitle = 'Mentions légales';
// header-solid ne charge pas connexion.css/contact-modal.css — sans eux les
// modales (.auth-modal) rendent sans leur layout sur cette page.
$additionalStyles = '<link rel="stylesheet" href="/assets/css/components/connexion.css?v=3">'
    . '<link rel="stylesheet" href="/assets/css/components/contact-modal.css">'
    . '<link rel="stylesheet" href="/assets/css/components/legal-doc.css">';
// Layout pleine largeur (navbar opaque) — le header hero transparent rend les
// liens invisibles sur fond clair. modals.php fournit legal-doc.css + les modales.
require $rootPath . '/templates/layouts/header-solid.php';
require $rootPath . '/templates/layouts/modals.php';
?>

<main class="container py-5">
  <?php require $rootPath . '/templates/legal/mentions-content.php'; ?>
</main>

<?php require $rootPath . '/templates/layouts/footer.php'; ?>
