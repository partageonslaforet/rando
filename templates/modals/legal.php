<?php
/**
 * localisation: templates/modals/legal.php
 * Role: Modales légales — Politique de confidentialité (#privacyModal) et
 *       Mentions légales (#legalMentionsModal), corps scrollable.
 * Usage: chargée via templates/layouts/modals.php ; contenu partagé avec les pages
 *        dédiées via templates/legal/*-content.php.
 */

?>
<link rel="stylesheet" href="/assets/css/components/legal-doc.css">
<!-- Modale : Politique de confidentialité -->
<div class="modal fade legal-modal auth-modal" id="privacyModal" tabindex="-1" aria-labelledby="privacyModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div class="auth-icon" aria-hidden="true">
          <i class="bi bi-shield-lock"></i>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body">
        <h5 class="modal-title" id="privacyModalLabel">Politique de confidentialité</h5>
        <p class="auth-intro">Comment vos données sont collectées, utilisées et protégées sur le site.</p>
        <?php include __DIR__ . '/../legal/confidentialite-content.php'; ?>
        <div class="legal-modal-actions">
          <a href="/pages/politique-confidentialite.php" class="legal-page-link">Ouvrir la version page</a>
          <button type="button" class="btn btn-success btn-sm" data-bs-dismiss="modal">Fermer</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modale : Mentions légales -->
<div class="modal fade legal-modal auth-modal" id="legalMentionsModal" tabindex="-1" aria-labelledby="legalMentionsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div class="auth-icon" aria-hidden="true">
          <i class="bi bi-file-text"></i>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body">
        <h5 class="modal-title" id="legalMentionsModalLabel">Mentions légales</h5>
        <p class="auth-intro">Éditeur du site, hébergeur et propriété intellectuelle.</p>
        <?php include __DIR__ . '/../legal/mentions-content.php'; ?>
        <div class="legal-modal-actions">
          <a href="/pages/mentions-legales.php" class="legal-page-link">Ouvrir la version page</a>
          <button type="button" class="btn btn-success btn-sm" data-bs-dismiss="modal">Fermer</button>
        </div>
      </div>
    </div>
  </div>
</div>
