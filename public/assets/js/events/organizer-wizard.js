/**
 * Fichier: /assets/js/events/organizer-wizard.js
 * Rôle: création d'un profil organisateur depuis le wizard de création
 *       d'événement, sans quitter l'étape « Photos et aperçu ».
 * Dépendances: /assets/js/user/organizer-modal.js, templates/modals/organizer.php.
 *
 * Après enregistrement : le nouveau profil est ajouté au select
 * #organizerId et sélectionné automatiquement.
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // Diagnostic de la chaîne de dépendances
    if (!window.OrganizerModal) {
        console.error('[OrganizerWizard] window.OrganizerModal absent : /assets/js/user/organizer-modal.js non chargé (réseau, cache ou CSP).');
        return;
    }
    if (!document.getElementById('organizerModal')) {
        console.error('[OrganizerWizard] #organizerModal absent du DOM : include templates/modals/organizer.php manquant.');
        return;
    }

    // Déclencheurs branchés AVANT init : même si init() échoue,
    // le clic produit un diagnostic exploitable dans la console.
    const triggers = document.querySelectorAll('[data-open-organizer-modal]');
    if (!triggers.length) {
        console.warn('[OrganizerWizard] aucun déclencheur [data-open-organizer-modal] trouvé.');
    }
    triggers.forEach(function (trigger) {
        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            window.OrganizerModal.open();
        });
    });

    try {
        window.OrganizerModal.init({
            onSuccess: function (profileId, info) {
                const select = document.getElementById('organizerId');

                if (select && profileId) {
                    if (!select.querySelector('option[value="' + profileId + '"]')) {
                        const option = document.createElement('option');
                        option.value = String(profileId);
                        option.textContent = info.name + (info.email ? ' (' + info.email + ')' : '');
                        select.appendChild(option);
                    }
                    select.value = String(profileId);
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }

                // La bannière « vous n'avez pas encore de profil » n'a plus lieu d'être
                document.querySelector('.organizer-cta-banner')?.remove();

                const modalEl = document.getElementById('organizerModal');
                if (modalEl && window.bootstrap) {
                    bootstrap.Modal.getInstance(modalEl)?.hide();
                }
            }
        });
    } catch (error) {
        console.error('[OrganizerWizard] OrganizerModal.init() a échoué:', error);
    }
});
