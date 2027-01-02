<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<section class="widget interval-table report" id="report-<?= $key ?>" data-widget="<?= $key ?>" data-width="<?= $width ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2><?= DashboardViews::WIDGETS[$key] ?></h2>
    <?php if (isset($reportYears[$key])) {
        $reportYear = $reportYears[$key];
        [$months, $yearTotal] = $this->calendar($days, $reportYear);
        $exportable = $this->canExport($yearTotal);
        ?>
        <form class="widget-period-choice" method="get" action="./#report-<?= $key ?>">
            <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
            <?php foreach ($query as $field => $value) {
                if (is_string($value)) { ?>
                    <input type="hidden" name="<?= escapeAccount($field) ?>" value="<?= escapeAccount($value) ?>">
                <?php }
            }
            foreach ($query['curves'] ?? [] as $curve) { ?>
                <input type="hidden" name="curves[]" value="<?= escapeAccount($curve) ?>">
            <?php }
            foreach ($ranges as $type => $preset) {
                if ($type !== $key) { ?>
                    <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($preset) ?>">
                <?php }
            } ?>
            <label>Kalenderjahr
                <select name="range[<?= escapeAccount($key) ?>]">
                    <option value="inherit">Dashboard · <?= (int) $default ?></option>
                    <?php foreach ($overview['years'] as $option) { ?>
                        <option value="year:<?= $option ?>"<?= ($ranges[$key] ?? '') === 'year:' . $option ? ' selected' : '' ?>><?= $option ?></option>
                    <?php } ?>
                </select>
            </label>
            <button type="submit">Anzeigen</button>
            <?php if ($exportable) { ?>
                <button type="button" data-export-report="<?= (int) $reportYear ?>" hidden
                        aria-label="<?= escapeAccount(DashboardViews::WIDGETS[$key]) ?> als CSV">CSV</button>
            <?php } ?>
        </form>
    <?php } ?>
    <?php if (isset($reportError)) { ?>
        <p><?= escapeAccount($reportError) ?></p>
    <?php } elseif (!$days || ($key !== 'comparison' && !$yearTotal)) { ?>
        <p>Keine auswertbaren Minuten.</p>
    <?php } else { ?>
        <?php require __DIR__ . '/' . static::BODY . '.php'; ?>
        <p class="metric-note">Nur erfasste Minuten in Profilzeit. Lücken und Teilmonate werden nicht hochgerechnet.</p>
        <?php if ($key !== 'annual') { ?>
            <p class="metric-note">Betriebsarten werden aus Status und Ladeausgängen abgeleitet. Starts zählen beobachtete Verdichterstarts in der jeweiligen Betriebsart. AZ aus zeitgleich erfasster Nettowärme und Strom. Ein Strich steht für fehlende oder nicht berechenbare Werte.</p>
        <?php } ?>
    <?php } ?>
</section>
