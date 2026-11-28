<?php
/**
 * templates/home.php
 * Role: Template de la page d'accueil. Charge les composants filtres, calendrier, carte et liste d'événements.
 * Usage: Inclus par index.php pour afficher la home.
 * Dépendances: vendor/autoload.php, includes/init.php, src/Models/EventManager.php, composants dans templates/components/
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../src/Models/EventManager.php';

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception("PDO non initialisé");
    }
    $eventManager = new EventManager($pdo);
} catch (Exception $e) {
    error_log("Erreur: " . $e->getMessage());
    die("Une erreur est survenue lors de l'initialisation.");
}

// Inclure les composants nécessaires
include __DIR__ . '/components/hero-section/hero-section.php';
include __DIR__ . '/components/filters/temporal.php';
include __DIR__ . '/components/filters/categories.php';
include __DIR__ . '/components/filters/date-filter.php';
include __DIR__ . '/components/filters/distance.php';
include __DIR__ . '/components/calendar/calendar.php';
include __DIR__ . '/components/map/leaflet-map.php';
include __DIR__ . '/components/events/events-list.php';
include __DIR__ . '/components/sponsors/sponsor-strip.php';
?>
    <!-- Hero Section -->
    <?php render_hero_section(); ?>

    <!-- Conteneur principal -->
    <div class="container mx-auto px-4 mt-4">
        <!-- Bandeau partenaire : même cadre que les cartes filtres -->
        <?php render_sponsor_strip(); ?>

        <!-- Section des filtres -->
        <div class="row mb-4">
            <!-- Colonne 60% : carte filtres + carte distance séparées -->
            <div class="col-12 col-lg-7 mb-4 mb-lg-0 d-flex flex-column gap-3">
                <div class="filters">
                    <?php render_temporal_filters($pdo); ?>
                </div>
                <div class="filters-toggle-row">
                    <button type="button" class="filters-toggle" aria-expanded="false" aria-controls="filtersPanel calendarCol">
                        <span class="filters-toggle-label">Filtres</span>
                        <span class="filters-tags"></span>
                        <span class="filters-chevron" aria-hidden="true"></span>
                    </button>
                    <button type="button" class="filters-reset" hidden title="Réinitialiser les filtres" aria-label="Réinitialiser tous les filtres">
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                    </button>
                </div>
                <div id="filtersPanel" class="filters-collapsible d-flex flex-column gap-3">
                    <div class="filters">
                        <?php render_category_filters($pdo); ?>
                    </div>
                    <div class="filters">
                        <?php render_date_filters(); ?>
                    </div>
                    <div class="filters">
                        <?php render_distance_filter(); ?>
                    </div>
                </div>
            </div>
            <!-- Colonne 40% pour le calendrier — repliée avec les filtres sur mobile -->
            <div id="calendarCol" class="filters-collapsible col-12 col-lg-5">
             <?php render_calendar($pdo); ?>
            </div>
        </div>

        <!-- Carte sur toute la largeur -->
        <div class="row mb-4">
            <div class="col-12">
                <?php render_map($pdo); ?>
            </div>
        </div>
        
        <!-- Liste d'événements -->
        <?php render_events_list(); ?>
    </div>