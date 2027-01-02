<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($overview)) {
    exit;
}

$curves = $widgetContext['curves'];
$sensor = $widgetContext['sensor'];
$uptimeYear = $widgetContext['uptimeYear'];
?>
<?php require __DIR__ . '/dashboard-views.php'; ?>
<?php $onlyStatus = !array_diff_key($view['layout'], PlantStatus::TITLES, ['uptime'=>true,'installation'=>true]); ?>
<form class="dashboard-filter" method="get" aria-label="Dashboard filtern">
    <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
    <?php if (isset($query['uptime_year'])) { ?>
        <input type="hidden" name="uptime_year" value="<?= $uptimeYear ?>">
    <?php } ?>
    <?php foreach ($query['curves'] ?? [] as $curve) { ?>
        <input type="hidden" name="curves[]" value="<?= escapeAccount($curve) ?>">
    <?php } ?>
    <?php if (isset($query['sensor'])) { ?>
        <input type="hidden" name="sensor" value="<?= escapeAccount($sensor) ?>">
    <?php } ?>
    <?php foreach ($ranges as $type => $choice) { ?>
        <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($choice) ?>">
    <?php } ?>
    <?php if (!$onlyStatus) { ?>
    <fieldset>
        <legend>Zeitraum</legend>
        <?php foreach (Dashboard::PERIODS as $value => $label) { ?>
            <label><input type="radio" name="period" value="<?= $value ?>"<?= $overview['period'] === $value ? ' checked' : '' ?>><span><?= $label ?></span></label>
        <?php } ?>
    </fieldset>
    <label class="year-choice">Kalenderjahr
        <select name="year">
            <?php foreach ($overview['years'] as $year) { ?>
                <option<?= (string) $year === $overview['year'] ? ' selected' : '' ?>><?= $year ?></option>
            <?php } ?>
        </select>
    </label>
    <label class="season-choice">Erkannte Heizperiode
        <select name="season" data-series="<?= escapeAccount($overview['selected']) ?>">
            <?php if (!$overview['seasons']) { ?>
                <option disabled selected>Keine Heizperiode erkannt</option>
            <?php } ?>
            <?php foreach ($overview['seasons'] as $start => $season) { ?>
                <option value="<?= $start ?>"<?= $overview['season'] === $start ? ' selected' : '' ?>>
                    <?= implode('.', array_reverse(explode('-', $start))) ?> – <?= $season['open'] ? 'offen' : implode('.', array_reverse(explode('-', $season['end']))) ?>
                </option>
            <?php } ?>
        </select>
    </label>
    <div class="custom-dates">
        <label>Startdatum<input type="date" name="start" value="<?= escapeAccount($overview['startDate']) ?>"></label>
        <label>Enddatum (inklusive)<input type="date" name="end" value="<?= escapeAccount($overview['endDate']) ?>"></label>
    </div>
    <?php } ?>
    <?php if (count($overview['devices']) > 1) { ?>
    <label>Wärmepumpe
        <select name="series">
            <?php foreach ($overview['devices'] as $id => $option) { ?>
                <option value="<?= escapeAccount($id) ?>"<?= $id === $overview['selected'] ? ' selected' : '' ?>><?= escapeAccount(implode(' · ', [$option['tenant'], $option['plant'], $option['label']])) ?></option>
            <?php } ?>
        </select>
    </label>
    <?php } ?>
    <?php if (!$onlyStatus || count($overview['devices']) > 1) { ?>
        <button type="submit">Aktualisieren</button>
    <?php } ?>
</form>
<?php if (!$onlyStatus && $overview['period'] === 'season') { ?>
    <p class="metric-note">Geschätzt anhand der Sollvorlauftemperatur von Heizkreis 1. Erforderliche Anzahl aufeinanderfolgender Tage für Beginn und Ende · <?= (int) $settings['season_days'] ?>. Tage ohne Heizung zählen nur bei vollständiger Erfassung. Offene Perioden reichen bis zum letzten Messtag.</p>
<?php } ?>
<?php
if (!$onlyStatus && isset($overview['problem'])) {
    echo '<p class="missing" role="alert">' . escapeAccount($overview['problem']) . '</p>';
}
$metrics = $overview['summary'] ?? ['boundary'=>true];
$intervals = $overview['intervals'] ?? [];
?>
<?php if (!$onlyStatus && $intervals) { ?>
<p class="period-label">
    <?php if ($overview['period'] === 'season' && $profileTime->zone->getName() !== $overview['device']['tz_name']) { ?>
        <?= escapeAccount($intervals[0]['from']) ?> bis <?= escapeAccount(end($intervals)['until']) ?> · Heiztage nach Anlagenzeit
    <?php } elseif (in_array($overview['period'], ['custom','year','season'], true)) { ?>
        <?= escapeAccount(substr($intervals[0]['from'], 0, 10)) ?> bis einschließlich <?= escapeAccount(implode('.', array_reverse(explode('-', $overview['endDate'])))) ?>
    <?php } else { ?>
        <?= escapeAccount($intervals[0]['from']) ?> bis <?= escapeAccount(end($intervals)['until']) ?> · Ende der letzten importierten Stunde
    <?php } ?>
</p>
<?php } ?>
<div class="widget-grid">
    <?php foreach ($view['layout'] as $key => $width) {
        if (!$view['id'] && in_array($viewKey, ['cards','heating'], true)
            && in_array($key, DashboardViews::HEATING_BANDS, true) && ($widgetContext['cardTotals'][$key]['input'] ?? 0) <= 0) {
            continue;
        }
        Widget::display($key, $width, $widgetContext + compact('overview','widgetData','ranges','query','viewKey','view','onlyStatus','profileTime'));
    } ?>
</div>
