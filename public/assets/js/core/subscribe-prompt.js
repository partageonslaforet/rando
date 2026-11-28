/**
 * localisation: public/assets/js/core/subscribe-prompt.js
 * Rôle: Affiche une seule fois par visiteur la modale de rappel
 *       (#subscribeReminderModal) qui renvoie vers la modale
 *       d'abonnement existante (#subscribersModal).
 * Dépendances: Bootstrap modal, templates/modals/subscribe-reminder.php,
 *              templates/modals/subscribers.php
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'pf_subscribe_reminder_seen';
    var DELAY_MS = 4000;

    document.addEventListener('DOMContentLoaded', function () {
        var reminderEl = document.getElementById('subscribeReminderModal');
        var subscribersEl = document.getElementById('subscribersModal');
        if (!reminderEl || typeof bootstrap === 'undefined') return;

        try {
            if (localStorage.getItem(STORAGE_KEY)) return;
        } catch (e) {
            return; // localStorage indisponible (navigation privée stricte)
        }

        setTimeout(function () {
            // Si une modale est déjà ouverte, on ne fait rien : le flag
            // n'est pas posé, le rappel pourra réapparaître à la prochaine visite.
            if (document.querySelector('.modal.show')) return;
            bootstrap.Modal.getOrCreateInstance(reminderEl).show();
        }, DELAY_MS);

        var markSeen = function () {
            try { localStorage.setItem(STORAGE_KEY, '1'); } catch (e) {}
        };

        // « Ne plus me rappeler » : fermeture définitive.
        // « Plus tard » et la croix ne posent pas le flag : le rappel
        // réapparaîtra à la prochaine visite.
        var dismiss = document.getElementById('subscribeReminderDismiss');
        if (dismiss) {
            dismiss.addEventListener('click', function () {
                markSeen();
                bootstrap.Modal.getOrCreateInstance(reminderEl).hide();
            });
        }

        var cta = document.getElementById('subscribeReminderCta');
        if (cta && subscribersEl) {
            cta.addEventListener('click', function () {
                markSeen();
                var openSubscribers = function () {
                    reminderEl.removeEventListener('hidden.bs.modal', openSubscribers);
                    bootstrap.Modal.getOrCreateInstance(subscribersEl).show();
                };
                reminderEl.addEventListener('hidden.bs.modal', openSubscribers);
                bootstrap.Modal.getOrCreateInstance(reminderEl).hide();
            });
        }
    });
})();
