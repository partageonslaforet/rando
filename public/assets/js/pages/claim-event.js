/**
 * Fichier: /assets/js/pages/claim-event.js
 * Rôle: ouvre automatiquement la modal #claimResultModal (résultat de la
 *       revendication) si elle est présente dans la page.
 * Fallback: si bootstrap est absent, la modal reste masquée — le contenu de
 *           la carte en arrière-plan affiche déjà le même message.
 * Claim+register: le claim_token est transmis à register.php via
 *           dataset.claimToken → compte auto-vérifié + session créée → après
 *           reload, la revendication est re-soumise automatiquement
 *           (flag sessionStorage 'claimAutoSubmit').
 */
(function () {
  'use strict';

  const el = document.getElementById('claimResultModal');
  if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;

  const claimToken = new URLSearchParams(window.location.search).get('token');

  // Reprise après inscription via le lien claim : la session existe déjà
  // (auto-login côté register.php) → on soumet directement la revendication.
  if (claimToken && sessionStorage.getItem('claimAutoSubmit') === '1') {
    sessionStorage.removeItem('claimAutoSubmit');
    const claimForm = el.querySelector('form[method="post"]');
    if (claimForm) {
      claimForm.submit();
      return;
    }
  }

  const claimModal = bootstrap.Modal.getOrCreateInstance(el);
  claimModal.show();

  // Bouton auth : ferme la modal claim puis ouvre la modal ciblée
  // (data-auth-target = login si le compte existe, register sinon).
  // L'email destinataire du lien est pré-rempli (data-auth-email).
  const authBtn = el.querySelector('[data-claim-auth]');
  if (authBtn) {
    authBtn.addEventListener('click', () => {
      const targetId = authBtn.dataset.authTarget === 'register' ? 'registerModal' : 'loginModal';
      const email    = authBtn.dataset.authEmail || '';
      const target   = document.getElementById(targetId);
      if (!target) return;

      el.addEventListener('hidden.bs.modal', () => {
        bootstrap.Modal.getOrCreateInstance(target).show();
        const emailInput = target.querySelector('input[type="email"]');
        if (emailInput && email) emailInput.value = email;
      }, { once: true });
      claimModal.hide();

      // Après une inscription réussie, recharge la page : la session est créée
      // par register.php (claim_token = preuve de la boîte mail) et la
      // revendication est re-soumise automatiquement (claimAutoSubmit).
      if (targetId === 'registerModal') {
        let submitted = false;
        const form = target.querySelector('#registerForm');

        // Transmet le claim_token : le serveur auto-vérifie + connecte le compte
        if (form && claimToken) form.dataset.claimToken = claimToken;
        if (form) form.addEventListener('submit', () => { submitted = true; });

        target.addEventListener('hidden.bs.modal', () => {
          const err = target.querySelector('#registerError');
          const failed = err && err.style.display === 'block';
          if (submitted && !failed) {
            if (claimToken) sessionStorage.setItem('claimAutoSubmit', '1');
            setTimeout(() => window.location.reload(), 2000);
          }
          submitted = false;
        });

        // La modale reste ouverte sur « Bienvenue ! » après inscription :
        // on la referme seul pour enchaîner reload → claim automatique.
        const successPanel = target.querySelector('#registerSuccess');
        if (successPanel) {
          const observer = new MutationObserver(() => {
            if (!successPanel.classList.contains('is-hidden')) {
              observer.disconnect();
              setTimeout(() => {
                const m = bootstrap.Modal.getInstance(target);
                if (m) m.hide();
              }, 1800);
            }
          });
          observer.observe(successPanel, { attributes: true, attributeFilter: ['class'] });
        }
      }
    });
  }

  // "Changer de compte" : déconnexion via l'API puis reload —
  // le token reste dans l'URL, la modal repasse en état « non connecté ».
  const logoutBtn = el.querySelector('[data-claim-logout]');
  if (logoutBtn) {
    logoutBtn.addEventListener('click', async () => {
      logoutBtn.disabled = true;
      try {
        await fetch('/api/auth/logout.php');
      } catch (e) { /* même en cas d'échec réseau on recharge */ }
      window.location.reload();
    });
  }
})();
