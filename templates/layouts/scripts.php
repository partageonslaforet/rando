<?php
/**
 * localisation: templates/layouts/scripts.php
 * Role: Layout : Scripts
 * Usage: Inclusion des scripts JS communs en fin de page
 * Dépendances: Aucune
 */
// Scripts communs à toutes les pages
// Le paquet "home" (carte, calendrier, filtres, init) n'est chargé
// que sur la page d'accueil ; le paquet "core" (UI globale : modales,
// auth, header) est chargé partout.
$plfHomeUris = ['/', '/index.php'];
$plfIsHome = in_array(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), $plfHomeUris, true);
?>

<?php if ($plfIsHome): ?>
<!-- Initialisation des données (page d'accueil uniquement) -->
<script>
    <?php if (isset($events)): ?>
    window.allEvents = <?= json_encode($events, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    <?php endif; ?>
    <?php if (isset($eventsByPeriod)): ?>
    window.eventsByPeriod = <?= json_encode($eventsByPeriod, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    <?php endif; ?>
    <?php if (isset($eventCounts)): ?>
    window.eventCounts = <?= json_encode($eventCounts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    <?php endif; ?>
    // Versions (cache-buster) pour les scripts chargés à la demande par lazy-mount.js
    window.plfAssetVersions = {
        map: <?= @filemtime(__DIR__ . '/../../public/assets/js/home/map.js') ?: 1 ?>,
        calendar: <?= @filemtime(__DIR__ . '/../../public/assets/js/home/calendar.js') ?: 1 ?>
    };
</script>
<?php endif; ?>

<!-- Scripts de base (toutes les pages) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<?php if ($plfIsHome): ?>
<!-- Scripts personnalisés accueil (dans l'ordre des dépendances) -->
<script src="/assets/js/home/filters.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/home/filters.js') ?: 1 ?>"></script>
<script src="/assets/js/home/distance.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/home/distance.js') ?: 1 ?>"></script>
<script src="/assets/js/home/sponsor-rotate.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/home/sponsor-rotate.js') ?: 1 ?>"></script>

<!-- Carte (Leaflet+map.js) et calendrier (FullCalendar+calendar.js) :
     chargés uniquement quand le visiteur s'en approche -->
<script src="/assets/js/core/lazy-mount.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/core/lazy-mount.js') ?: 1 ?>"></script>
<?php endif; ?>

<!-- Scripts core (toutes les pages : modales, auth, header…) -->
<script src="/assets/js/core/modals.js?v=3"></script>
<!-- events-api.js est requis par subscribers.js (modale S'abonner) -->
<script src="/assets/js/core/events-api.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/core/events-api.js') ?: 1 ?>"></script>
<script src="/assets/js/core/auth.js?v=6"></script>
<script src="/assets/js/core/header.js?v=2"></script>
<script src="/assets/js/core/contact.js?v=1"></script>
<script src="/assets/js/core/subscribers.js"></script>
<script src="/assets/js/core/subscribe-prompt.js"></script>
<script src="/assets/js/core/guide.js?v=3"></script>
<script src="/assets/js/core/manage-link.js"></script>
<?php if ($plfIsHome): ?>
<script src="/assets/js/core/init.js?v=<?= @filemtime(__DIR__ . '/../../public/assets/js/core/init.js') ?: 1 ?>"></script>
<?php endif; ?>
