<?php
/**
 * localisation: templates/components/filters/date-filter.php
 * Role: Composant : Filtre temporel fin (raccourcis + mois glissants)
 * Usage: Bloc B des filtres, insere entre le bloc Periode/Categories et le bloc Distance.
 *        Les pastilles sont calculees dans le perimetre periode ∩ categorie (voir updateCounters).
 * Dependances: window.currentFilters.dateFilter (filters.js)
 */
function render_date_filters() {
    static $monthNames = [1 => 'Janv', 'Févr', 'Mars', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sept', 'Oct', 'Nov', 'Déc'];

    // 12 mois glissants a partir du mois courant ; annee affichee quand elle change
    $months = [];
    $first = new DateTime('first day of this month');
    for ($i = 0; $i < 12; $i++) {
        $d = (clone $first)->modify("+{$i} months");
        $label = $monthNames[(int) $d->format('n')];
        if ($i === 0 || $d->format('m') === '01') {
            $label .= " '" . $d->format('y');
        }
        $months[] = ['key' => $d->format('Y-m'), 'label' => $label];
    }
    ?>
    <div class="date-filter">
        <div class="date-filter-presets" role="group" aria-label="Raccourcis de période">
            <button type="button" class="btn btn-light" data-datefilter="weekend">Week-end<span class="badge">0</span></button>
            <button type="button" class="btn btn-light" data-datefilter="next3m">3 prochains mois<span class="badge">0</span></button>
            <button type="button" class="btn btn-light" data-datefilter="year">Toute l'année<span class="badge">0</span></button>
        </div>
        <div class="date-filter-months" role="group" aria-label="Filtre par mois">
            <?php foreach ($months as $m): ?>
                <button type="button" class="btn btn-light" data-datefilter="month:<?= $m['key'] ?>"><?= $m['label'] ?><span class="badge">0</span></button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}
?>
