<?php
/**
 * localisation: pages/politique-confidentialite.php
 * Role: Politique de confidentialité (RGPD) — inventaire réel des traitements du site.
 * Usage: GET /pages/politique-confidentialite.php
 * Dépendances: includes/config.php, templates/components/header|footer.
 * A jour au: 2026-10-24 — revoir après tout ajout de traitement (analytics, paiement…).
 */

$rootPath = realpath(__DIR__ . '/..');
require_once $rootPath . '/includes/config.php';
require_once $rootPath . '/logs/error.log.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$pageTitle = 'Politique de confidentialité';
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
  <?php require $rootPath . '/templates/legal/confidentialite-content.php'; ?>
</main>

<?php require $rootPath . '/templates/layouts/footer.php'; ?>
