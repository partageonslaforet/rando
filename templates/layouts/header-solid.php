<?php
/**
 * localisation: templates/layouts/header-solid.php
 * Role: Layout : Header Solid
 * Usage: Variante d en-tête avec fond opaque
 * Dépendances: includes/flash_messages.php
 */
// La session est déjà démarrée dans les fichiers qui incluent header-solid.php

// Inclure les messages flash
require_once __DIR__ . '/../../includes/flash_messages.php';
displayFlashMessages();

// Pastille rappel : l'utilisateur connecté n'a pas de profil organisateur
require_once __DIR__ . '/../../includes/functions.php';
$showOrganizerBadge = !empty($_SESSION['user_id']) && !userHasOrganizerProfile();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - ' : '' ?>Partageons La Forêt</title>
    <link rel="icon" type="image/png" href="/assets/images/logoplfrond.png">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet" integrity="sha384-DeN988K4Vg0cDrUgVHjrVM0+ogMrXsv0AZYIH40/9VGpjC7zi8TFGdnPwL1EkU/T" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha384-blOohCVdhjmtROpu8+CfTnUWham9nkX7P7OZQMst+RUnhtoY/9qemFAkIKOYxDI3" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css?v=3">
    <link rel="stylesheet" href="/assets/css/layout/header-solid.css">
    
    <!-- Additional Styles -->
    <?= isset($additionalStyles) ? $additionalStyles : '' ?>
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://unpkg.com/leaflet-control-geocoder@42.0.0/dist/Control.Geocoder.js" integrity="sha384-oI0UXHWXwXkhUz1BECi8/0DB2U2kjSwmSbZrKyxpRYBWZmmIWrEaUSx6IzEzrbH8" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <!-- Custom JS -->
    <script>
        
        $(document).ready(function() {
            
            // Écouter les événements sur le menu lui-même
            $('.dropdown-menu').on('show.bs.dropdown', function () {
            }).on('shown.bs.dropdown', function () {
            }).on('hide.bs.dropdown', function () {
            }).on('hidden.bs.dropdown', function () {
            });

            // Écouter le clic sur le bouton
            $('#navbarDropdown').on('click', function(e) {
                // Forcer l'ouverture/fermeture
                $(this).dropdown('toggle');
            });
        });

    </script>
</head>
<body> 
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <div class="navbar-brand-container">
                <a class="navbar-brand" href="/">Partageons La Forêt</a>
                <span class="publish-text">Publiez vos événements c'est GRATUIT !</span>
            </div>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link" href="/">Tous les Événements</a>
                    </li>
                    <li class="nav-item">
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <a class="nav-link" href="/?create=1">Créer un Événement</a>
                        <?php else: ?>
                            <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#loginModal">Créer un Événement</a>
                        <?php endif; ?>
                    </li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                            <li class="nav-item">
                                <a href="/pages/admin/dashboard.php" class="nav-link">Administration</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link btn-connexion" href="javascript:void(0);" onclick="logout()">Déconnexion</a>
                            </li>
                        <?php else: ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link btn-connexion dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    Mon Compte
                                    <?php if ($showOrganizerBadge): ?>
                                        <span class="org-badge" title="Créez votre profil organisateur pour gagner en visibilité" aria-label="Profil organisateur à créer">!</span>
                                    <?php endif; ?>
                                </a>
                                <ul class="dropdown-menu" id="accountDropdown" aria-labelledby="navbarDropdown">
                                    <li><a class="dropdown-item" href="<?= $showOrganizerBadge ? '/pages/user/profile.php?tab=organizer&new=1' : '/pages/user/profile.php' ?>">Mon Profil<?php if ($showOrganizerBadge): ?><span class="org-badge" aria-hidden="true">!</span><?php endif; ?></a></li>
                                    <li><a class="dropdown-item" href="/pages/user/my-events.php">Mes Événements</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="javascript:void(0);" onclick="logout()">Déconnexion</a></li>
                                </ul>
                            </li>
                        <?php endif; ?>
                    <?php else: ?>
                        <li class="nav-item">
                            <a href="#" class="nav-link btn-connexion" id="loginButton" data-bs-toggle="modal" data-bs-target="#loginModal">Connexion</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

</body>
