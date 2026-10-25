/**
 * Fichier: /assets/js/admin/subscriber-notifications-toggle.js
 * Rôle: bouton kill-switch « Notifs abonnés » sur pages/admin/events.php —
 *       GET état courant au chargement, POST pour basculer.
 *       Le flag vit côté serveur (config/subscriber-notifications.off,
 *       lu par Subscribers::notifyEvent → couvre tous les appels).
 * Dépendances: /api/admin/notifications/subscriber-toggle.php
 */
(function () {
  'use strict';

  var ENDPOINT = '/api/admin/notifications/subscriber-toggle.php';
  var btn = document.getElementById('subscriberNotifToggle');
  if (!btn) return;

  function render(enabled) {
    btn.dataset.enabled = enabled ? '1' : '0';
    btn.classList.remove('btn-success', 'btn-danger', 'btn-outline-secondary', 'btn-outline-warning');
    btn.classList.add(enabled ? 'btn-success' : 'btn-danger');
    btn.innerHTML = enabled
      ? '<i class="bi bi-bell"></i> Notifs abonnés : ON'
      : '<i class="bi bi-bell-slash"></i> Notifs abonnés : OFF';
    btn.title = enabled
      ? 'Les abonnés reçoivent les emails — cliquer pour couper (tests)'
      : 'Notifications abonnés COUPÉES — cliquer pour réactiver';
  }

  function renderError() {
    btn.classList.remove('btn-success', 'btn-danger');
    btn.classList.add('btn-outline-warning');
    btn.innerHTML = '<i class="bi bi-exclamation-triangle"></i> Notifs abonnés : état inconnu';
    btn.title = 'Impossible de lire l\'état du kill-switch — voir console';
  }

  // État initial
  fetch(ENDPOINT)
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.success) { render(!!data.enabled); } else { renderError(); }
    })
    .catch(function (e) {
      console.error('subscriberNotifToggle:', e);
      renderError();
    });

  btn.addEventListener('click', function () {
    var next = btn.dataset.enabled !== '1'; // inverse de l'état courant
    btn.disabled = true;
    fetch(ENDPOINT, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ enabled: next })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.success) {
          render(!!data.enabled);
        } else {
          window.alert('Erreur : ' + ((data && data.message) || 'bascule impossible'));
        }
      })
      .catch(function (e) {
        console.error('subscriberNotifToggle:', e);
        window.alert('Erreur de communication avec le serveur');
      })
      .finally(function () { btn.disabled = false; });
  });
})();
