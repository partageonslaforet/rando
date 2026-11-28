<?php
/**
 * localisation: templates/components/calendar/calendar.php
 * Role: Composant : Calendar
 * Usage: Affichage du calendrier FullCalendar
 * Dépendances: Aucune
 */
function render_calendar($pdo) {
    ?>
    <!-- FullCalendar Dependencies : le script est chargé au scroll
         par /assets/js/core/lazy-mount.js (voir scripts.php) -->
    <link href="/assets/css/vendor/fullcalendar.min.css" rel="stylesheet">

    <!-- Conteneur du calendrier -->
    <div class="calendar-container">
        <p class="calendar-label">AGENDA DES ÉVÉNEMENTS</p>
        <div id="calendar"></div>
        <div class="calendar-legend">
            <span class="legend-item">
                <span class="legend-dot" aria-hidden="true"></span>
                Événement disponible
            </span>
            <span class="legend-item">
                <span class="legend-square" aria-hidden="true"></span>
                Jour sélectionné
            </span>
        </div>
    </div>

    <!-- Styles et Scripts -->
    <link rel="stylesheet" href="/assets/css/components/calendar.css?v=<?= @filemtime((defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3)) . '/public/assets/css/components/calendar.css') ?: 1 ?>">
    <!-- calendar.js chargé au scroll par lazy-mount.js -->
    <?php
}
?>