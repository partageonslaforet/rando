<?php
/**
 * Modale de création/édition d'un profil organisateur.
 * Partagée entre /pages/user/profile.php et le wizard de création
 * d'événement (templates/modals/create-event.php).
 * Styles : /assets/css/components/organizer-modal.css
 * Logique : /assets/js/user/organizer-modal.js
 */
?>
<!-- Modal pour le profil organisateur -->
<div class="modal fade" id="organizerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content organizer-modal">
            <form id="organizerProfileForm" class="needs-validation" novalidate enctype="multipart/form-data">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title visually-hidden">Profil Organisateur</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-hero">
                    <nav class="modal-breadcrumb">Mon compte / Organisateur</nav>
                    <h3 class="modal-title-hero">Nouveau profil</h3>
                    <p class="modal-subtitle">Complétez les informations essentielles. Ces informations apparaîtront dans vos publications</p>
                </div>

                <div class="modal-body pt-3">
                    <input type="hidden" id="profile_id" name="profile_id">

                    <div class="mb-3">
                        <label for="org_logo" class="form-label">Logo de l'organisation</label>
                        <div class="logo-preview-container mb-2 is-hidden">
                            <div class="image-container">
                                <img id="logo_preview" src="" alt="Aperçu du logo">
                                <button type="button" class="btn-remove" id="remove_logo" title="Supprimer le logo">
                                    <i class="bi bi-x-circle-fill"></i>
                                </button>
                            </div>
                        </div>
                        <input type="file" class="form-control" id="org_logo" name="logo" accept="image/*">
                        <div class="form-text">Format accepté : JPG, PNG, GIF (max 5MB)</div>
                    </div>

                    <div class="mb-3">
                        <label for="org_name" class="form-label required-field">Nom de l'organisation</label>
                        <input type="text" class="form-control" id="org_name" name="name" required>
                        <div class="invalid-feedback">Le nom de l’organisation est requis.</div>
                    </div>
                    <div class="mb-3">
                        <label for="org_description" class="form-label">Description</label>
                        <textarea class="form-control" id="org_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="org_email" class="form-label">Email de contact</label>
                                <input type="email" class="form-control" id="org_email" name="email">
                                <div class="invalid-feedback">Veuillez entrer une adresse e-mail valide.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="org_phone" class="form-label">Téléphone</label>
                                <input type="tel" class="form-control" id="org_phone" name="phone">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="org_website" class="form-label">Site web</label>
                                <input type="url" class="form-control" id="org_website" name="website">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="org_address" class="form-label">Adresse</label>
                                <input type="text" class="form-control" id="org_address" name="address">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer d-flex flex-column flex-md-row justify-content-md-end">
                    <button type="submit" class="btn btn-secondary btn-save">Enregistrer</button>
                    <button type="button" class="btn btn-secondary btn-cancel" data-bs-dismiss="modal">Annuler</button>
                </div>
            </form>
        </div>
    </div>
</div>
