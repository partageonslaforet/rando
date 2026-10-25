<?php
/**
 * localisation: templates/legal/confidentialite-content.php
 * Role: Contenu HTML de la politique de confidentialité (partagé).
 * Usage: inclus par pages/politique-confidentialite.php ET par la modale #privacyModal.
 * Styles: public/assets/css/components/legal-doc.css — markup sémantique, scopé .legal-doc.
 */

?>
<article class="legal-doc">

<header class="legal-page-head">
  <span class="legal-page-icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
  <div>
    <h1>Politique de confidentialité</h1>
    <p class="legal-updated">Dernière mise à jour : octobre 2026</p>
  </div>
</header>

<p>Cette politique décrit les données personnelles traitées par le site
   <strong>rando.partageonslaforet.be</strong> (ci-après « le Site »), pourquoi elles
   le sont, combien de temps elles sont conservées et quels droits vous pouvez exercer.</p>

<h2>1. Responsable du traitement</h2>
<p>
  <strong>Partageons la Forêt</strong> — association de fait (sans personnalité juridique)<br>
  Contact vie privée : <a href="mailto:rando@partageonslaforet.be">rando@partageonslaforet.be</a>
</p>

<h2>2. Données collectées et finalités</h2>

<h3>2.1 Compte utilisateur</h3>
<ul>
  <li><strong>Données</strong> : nom, adresse e-mail, mot de passe (stocké sous forme de hachage irréversible).</li>
  <li><strong>Finalité</strong> : création et gestion du compte, publication et revendication d'événements.</li>
  <li><strong>Base légale</strong> : exécution du service (art. 6.1.b RGPD).</li>
</ul>

<h3>2.2 Organisateur d'événement</h3>
<ul>
  <li><strong>Données</strong> : adresse e-mail de contact de l'organisateur, nom/logo du club ou de l'association (profil organisateur).</li>
  <li><strong>Finalité</strong> : affichage public de l'événement, revendication de l'événement par lien tokenisé, notifications liées à l'événement.</li>
  <li><strong>Base légale</strong> : exécution du service et intérêt légitime (art. 6.1.b et 6.1.f RGPD).</li>
</ul>

<h3>2.3 Abonnement aux notifications (newsletter)</h3>
<ul>
  <li><strong>Données</strong> : adresse e-mail, préférences d'abonnement (région, type d'événements).</li>
  <li><strong>Finalité</strong> : envoi d'e-mails d'information sur les événements publiés.</li>
  <li><strong>Base légale</strong> : consentement (art. 6.1.a RGPD), retirable à tout moment via le lien « Gérer mes abonnements » ou « se désinscrire » présent dans chaque e-mail.</li>
</ul>

<h3>2.4 Données techniques de navigation</h3>
<ul>
  <li><strong>Données</strong> : adresse IP, user-agent, pages visitées, referrer, identifiant de session — table de statistiques interne.</li>
  <li><strong>Finalité</strong> : mesures d'audience internes (pages vues, compteur de vues des événements) et détection de trafic non humain.</li>
  <li><strong>Base légale</strong> : intérêt légitime (art. 6.1.f RGPD) — améliorer et sécuriser le Site.</li>
</ul>

<h3>2.5 Journaux de sécurité</h3>
<ul>
  <li><strong>Données</strong> : adresse IP, URI demandées, user-agent — journaux d'erreurs, journal des requêtes 404 et liste des IP bloquées (anti-scan/anti-abus).</li>
  <li><strong>Finalité</strong> : protection du Site contre les scans, abus et attaques.</li>
  <li><strong>Base légale</strong> : intérêt légitime (art. 6.1.f RGPD) — sécurité du système d'information.</li>
</ul>

<h3>2.6 Journal des e-mails envoyés</h3>
<ul>
  <li><strong>Données</strong> : adresse du destinataire, sujet et statut des e-mails transactionnels envoyés (vérification de compte, liens de revendication, notifications).</li>
  <li><strong>Finalité</strong> : traçabilité et diagnostic des envois.</li>
  <li><strong>Base légale</strong> : intérêt légitime (art. 6.1.f RGPD).</li>
</ul>

<h2>3. Cookies</h2>
<p>Le Site utilise uniquement un <strong>cookie de session technique</strong> indispensable à son
   fonctionnement (authentification, sécurité). Ce cookie est exempté de consentement.</p>
<p>Aucun cookie publicitaire ni cookie tiers de suivi n'est déposé : aucun bandeau de consentement
   n'est requis. Si un outil d'analyse ou tiers déposant des cookies est ajouté, un bandeau sera
   mis en place avant tout dépôt.</p>

<h2>4. Destinataires et sous-traitants</h2>
<p>Vos données peuvent être transmises aux prestataires suivants, dans la limite de ce qui est
   nécessaire au service :</p>
<div class="legal-table-wrap">
<table class="legal-table">
  <thead>
    <tr><th>Prestataire</th><th>Rôle</th><th>Données</th><th>Localisation</th></tr>
  </thead>
  <tbody>
    <tr><td>o2switch</td><td>Hébergement du site et serveur d'e-mails (SMTP)</td><td>Toutes les données hébergées ; adresses destinataires des e-mails</td><td>France (UE)</td></tr>
    <tr><td>OpenStreetMap Foundation</td><td>Tuiles de la carte interactive (Leaflet)</td><td>Adresse IP, user-agent (requêtes d'images de carte)</td><td>Royaume-Uni / UE</td></tr>
    <tr><td>jsDelivr, unpkg, cdnjs (Cloudflare)</td><td>Diffusion des librairies JS/CSS (Bootstrap, Leaflet, icônes)</td><td>Adresse IP, user-agent</td><td>CDN mondiaux (USA possible)</td></tr>
    <tr><td>Google Fonts</td><td>Police de caractères « Roboto »</td><td>Adresse IP, user-agent</td><td>Serveurs Google (USA possible)</td></tr>
  </tbody>
</table>
</div>
<p class="legal-note">Les transferts éventuels hors UE (CDN et Google Fonts) sont couverts par les
   clauses contractuelles types des fournisseurs concernés. Pour supprimer ces transmissions,
   il est prévu d'héberger ces ressources localement dans une prochaine version.</p>

<h2>5. Durées de conservation</h2>
<ul>
  <li><strong>Compte utilisateur</strong> : durée de vie du compte ; supprimé ou anonymisé sur demande.</li>
  <li><strong>Événements publiés</strong> : tant que l'événement est en ligne ; l'e-mail de contact peut être retiré ou remplacé sur demande.</li>
  <li><strong>Statistiques de visite (IP, pages vues)</strong> : 12 mois maximum, puis purge ou anonymisation.</li>
  <li><strong>Journaux de sécurité (requêtes 404, IP bannies)</strong> : durée courte de détection (fenêtre glissante) ; les IP bannies restent jusqu'à déblocage.</li>
  <li><strong>Journal des e-mails envoyés</strong> : 12 mois maximum.</li>
  <li><strong>Abonnés newsletter</strong> : jusqu'au retrait du consentement (désinscription).</li>
</ul>

<h2>6. Vos droits</h2>
<p>Vous disposez des droits suivants sur vos données :</p>
<ul>
  <li><strong>Accès</strong> — obtenir une copie de vos données ;</li>
  <li><strong>Rectification</strong> — corriger des données inexactes ;</li>
  <li><strong>Effacement</strong> — demander la suppression de votre compte et de vos données personnelles ;</li>
  <li><strong>Portabilité</strong> — recevoir vos données dans un format lisible par machine ;</li>
  <li><strong>Opposition et limitation</strong> — vous opposer à certains traitements (ex. statistiques) ;</li>
  <li><strong>Retrait du consentement</strong> — à tout moment pour la newsletter.</li>
</ul>
<p>Pour exercer ces droits : <a href="mailto:rando@partageonslaforet.be">rando@partageonslaforet.be</a>.
   Réponse sous un mois maximum.</p>

<h2>7. Sécurité</h2>
<ul>
  <li>Mots de passe stockés uniquement sous forme de hachage (algorithme fort).</li>
  <li>Connexion chiffrée HTTPS ; liens de vérification et de revendication à usage unique et à durée limitée.</li>
  <li>Protection anti-injection (requêtes préparées), anti-CSRF, limitation du débit des requêtes et blocage automatique des scans.</li>
</ul>

<h2>8. Réclamation</h2>
<p>Si vous estimez que vos droits ne sont pas respectés, vous pouvez introduire une réclamation
   auprès de l'<strong>Autorité de protection des données (APD)</strong> :</p>
<p>
  Rue de la Presse 35, 1000 Bruxelles — Belgique<br>
  <a href="https://www.autoriteprotectiondonnees.be" target="_blank" rel="noopener noreferrer">www.autoriteprotectiondonnees.be</a>
</p>

<h2>9. Modifications</h2>
<p>Cette politique peut être mise à jour pour refléter l'évolution du Site ou de la réglementation.
   La date de dernière mise à jour figure en haut de page.</p>

<p class="legal-see-also"><a href="/pages/mentions-legales.php" data-bs-toggle="modal" data-bs-target="#legalMentionsModal">Voir aussi : Mentions légales</a></p>

</article>
