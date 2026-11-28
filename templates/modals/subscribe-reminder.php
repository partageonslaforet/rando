<?php
/**
 * localisation: templates/modals/subscribe-reminder.php
 * Role: Modale de rappel : informe le visiteur que l'abonnement aux notifications existe
 * Usage: Affichée automatiquement une fois par visiteur via subscribe-prompt.js
 *        Le bouton « S'abonner » ouvre #subscribersModal
 * Dépendances: Bootstrap modal, public/assets/js/core/subscribe-prompt.js
 */
?>
<!-- Subscribe Reminder Modal -->
<div class="modal fade auth-modal" id="subscribeReminderModal" tabindex="-1" aria-labelledby="subscribeReminderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="auth-icon" aria-hidden="true">
                    <i class="bi bi-bell"></i>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body text-center">
                <h5 class="modal-title" id="subscribeReminderModalLabel">Ne manquez aucun événement</h5>
                <p class="auth-intro">Abonnez-vous pour recevoir les nouveaux événements par email.</p>
            </div>
            <div class="modal-footer d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-link btn-sm text-muted p-0" id="subscribeReminderDismiss">Ne plus me rappeler</button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Plus tard</button>
                    <button type="button" class="btn btn-primary-gradient" id="subscribeReminderCta">S'abonner</button>
                </div>
            </div>
        </div>
    </div>
</div>
