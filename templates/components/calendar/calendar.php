<?php
/**
 * localisation: templates/components/calendar/calendar.php
 * Role: Composant : Calendar
 * Usage: Affichage du calendrier FullCalendar
 * Dépendances: Aucune
 */
function render_calendar($pdo) {
    ?>
    <!-- FullCalendar Dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js" integrity="sha384-WfE/vOHqht3KDj6FvpwQUf3UxEPUHoGJ3w1yZ8rhpLWnVigt8HjXL2zXqtcfS7mf" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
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
    <script src="/assets/js/home/calendar.js"></script>
    <?php
}
?>