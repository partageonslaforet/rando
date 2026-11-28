/**
 * Fichier: /assets/js/user/organizer-modal.js
 * Rôle: logique partagée de la modale profil organisateur (#organizerModal).
 * Utilisation: /pages/user/profile.php et wizard création d'événement.
 * Dépendances: Fetch API (/api/organization-profil/update_profile.php), Bootstrap modal.
 *
 * API : window.OrganizerModal
 *   - init({ onSuccess }) : branche la modale. Sans onSuccess, recharge ?tab=organizer
 *     après enregistrement (comportement historique de la page profil).
 *   - open() : ouvre la modale en mode création.
 */
window.OrganizerModal = (function () {
    'use strict';

    let modalEl = null;
    let formEl = null;
    let logoPreview = null;
    let logoPreviewContainer = null;
    let removeLogoBtn = null;
    let logoInput = null;
    let logoChanged = false;
    let logoRemoved = false;
    let isSubmitting = false;
    let onSuccessCb = null;

    function showLogoPreview(src) {
        logoPreview.src = src;
        logoPreviewContainer.style.display = 'block';
    }

    function hideLogoPreview() {
        logoPreviewContainer.style.display = 'none';
        logoPreview.src = '';
    }

    function handleLogoChange(e) {
        const file = e.target.files[0];
        if (!file) {
            hideLogoPreview();
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/gif'].includes(file.type)) {
            alert('Seuls les fichiers JPG, PNG et GIF sont autorisés');
            e.target.value = '';
            hideLogoPreview();
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            alert('Le fichier est trop volumineux (max 5MB)');
            e.target.value = '';
            hideLogoPreview();
            return;
        }

        const reader = new FileReader();
        reader.onload = function (ev) {
            showLogoPreview(ev.target.result);
            logoChanged = true;
            logoRemoved = false;
        };
        reader.readAsDataURL(file);
    }

    async function handleSubmit(event) {
        event.preventDefault();
        event.stopPropagation();

        if (isSubmitting) return false;

        const submitBtn = event.target.querySelector('button[type="submit"]');
        if (!submitBtn) return false;

        try {
            submitBtn.disabled = true;
            isSubmitting = true;

            formEl.classList.add('was-validated');
            if (!formEl.checkValidity()) {
                submitBtn.disabled = false;
                isSubmitting = false;
                return false;
            }

            const formData = new FormData(formEl);

            const name = formData.get('name');
            if (!name || name.trim() === '') {
                document.getElementById('org_name')?.classList.add('is-invalid');
                throw new Error("Le nom de l'organisation est requis");
            }

            if (logoRemoved && !logoChanged) {
                formData.append('remove_logo', '1');
            }
            if (!logoChanged && !logoRemoved) {
                formData.delete('logo');
            }

            const response = await fetch('/api/organization-profil/update_profile.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.message || 'Une erreur est survenue');
            }

            if (typeof onSuccessCb === 'function') {
                onSuccessCb(data.profile_id || null, {
                    name: String(name).trim(),
                    email: (formData.get('email') || '').toString().trim()
                });
            } else {
                window.location.href = window.location.pathname + '?tab=organizer';
            }
        } catch (error) {
            console.error('[OrganizerModal] Erreur:', error);
            alert(error.message || 'Une erreur est survenue lors de la soumission du formulaire');
        } finally {
            submitBtn.disabled = false;
            isSubmitting = false;
        }

        return false;
    }

    /* Pré-remplit le formulaire en édition (carte .card[data-profile-id]
       présente uniquement sur la page profil) */
    function prefillForEdit(profileId) {
        const card = document.querySelector(`.card[data-profile-id="${profileId}"]`);
        if (!card) return;

        document.getElementById('org_name').value = card.querySelector('.card-title').textContent.trim();
        document.getElementById('org_description').value = card.querySelector('.card-text')?.textContent.trim() || '';
        document.getElementById('org_email').value = card.querySelector('.bi-envelope')?.parentNode.textContent.trim() || '';
        document.getElementById('org_phone').value = card.querySelector('.bi-telephone')?.parentNode.textContent.trim() || '';
        document.getElementById('org_website').value = card.querySelector('.bi-globe a')?.href || '';
        document.getElementById('org_address').value = card.querySelector('.bi-geo-alt')?.parentNode.textContent.trim() || '';

        const existingLogo = card.querySelector('.profile-logo');
        if (existingLogo && existingLogo.src && !existingLogo.src.includes('default-event.jpg')) {
            showLogoPreview(existingLogo.src);
        }
    }

    function init(options) {
        onSuccessCb = (options && typeof options.onSuccess === 'function') ? options.onSuccess : null;

        modalEl = document.getElementById('organizerModal');
        formEl = document.getElementById('organizerProfileForm');
        if (!modalEl || !formEl) return;

        logoPreview = document.getElementById('logo_preview');
        logoPreviewContainer = modalEl.querySelector('.logo-preview-container');
        removeLogoBtn = document.getElementById('remove_logo');
        logoInput = document.getElementById('org_logo');

        logoInput.addEventListener('change', handleLogoChange);

        removeLogoBtn.addEventListener('click', function () {
            hideLogoPreview();
            logoInput.value = '';
            logoChanged = false;
            logoRemoved = true;
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            formEl.reset();
            hideLogoPreview();
            logoChanged = false;
            logoRemoved = false;
            isSubmitting = false;
            formEl.classList.remove('was-validated');
            formEl.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

            // Modale empilée : Bootstrap retire .modal-open alors qu'une autre
            // modale (ex. wizard création d'événement) est encore visible.
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
        });

        modalEl.addEventListener('show.bs.modal', function (event) {
            isSubmitting = false;
            formEl.reset();
            hideLogoPreview();
            logoChanged = false;
            logoRemoved = false;

            const button = event.relatedTarget;
            const profileId = button?.getAttribute('data-profile-id');
            document.getElementById('profile_id').value = profileId || '';

            const titleEl = modalEl.querySelector('.modal-title');
            if (titleEl) {
                titleEl.textContent = profileId ? 'Modifier le profil' : 'Nouveau profil';
            }
            const titleHero = modalEl.querySelector('.modal-title-hero');
            if (titleHero) {
                titleHero.textContent = profileId ? 'Modifier le profil' : 'Nouveau profil';
            }

            if (profileId) {
                prefillForEdit(profileId);
            }

            // Empilement : placer la modale et son backdrop au-dessus des
            // modales déjà ouvertes (ex. #createEventModal).
            stackOnTop(modalEl);
        });

        formEl.addEventListener('submit', handleSubmit);
    }

    // Empile la modale et son backdrop au-dessus des modales déjà visibles.
    // Appelé depuis init (show.bs.modal) et open() : garantit l'affichage
    // au-dessus du wizard même si init() a échoué avant son installation.
    function stackOnTop(el) {
        const openCount = document.querySelectorAll('.modal.show').length;
        if (openCount <= 0) {
            el.style.zIndex = '';
            return;
        }
        el.style.zIndex = 1055 + openCount * 20;
        const onShown = function () {
            const backdrops = document.querySelectorAll('.modal-backdrop');
            const lastBackdrop = backdrops[backdrops.length - 1];
            if (lastBackdrop) {
                lastBackdrop.style.zIndex = parseInt(el.style.zIndex, 10) - 5;
            }
            el.removeEventListener('shown.bs.modal', onShown);
        };
        el.addEventListener('shown.bs.modal', onShown);
    }

    function open() {
        const el = modalEl || document.getElementById('organizerModal');
        if (!el) {
            console.error('[OrganizerModal] open() : #organizerModal introuvable dans le DOM.');
            return;
        }
        if (!window.bootstrap || !bootstrap.Modal) {
            console.error('[OrganizerModal] open() : bootstrap.Modal indisponible.');
            return;
        }
        stackOnTop(el);
        bootstrap.Modal.getOrCreateInstance(el).show();
    }

    return { init, open };
})();
