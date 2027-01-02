<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($uptimeYear, $overview, $viewKey)) {
    exit;
}
?>
<section class="widget uptime" id="uptime" data-widget="uptime" data-width="<?= $width ?>" aria-labelledby="uptime-title">
    <?php $this->widgetTools('uptime', $metrics); ?>
    <h2 id="uptime-title"><?= DashboardViews::WIDGETS['uptime'] ?></h2>
    <form method="get" action="./#uptime">
        <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
        <?php foreach ($query as $field => $value) {
            if ($onlyStatus && !in_array($field, ['series','sensor'], true)) {
                continue;
            }
            if ($field !== 'uptime_year' && is_string($value)) { ?>
                <input type="hidden" name="<?= escapeAccount($field) ?>" value="<?= escapeAccount($value) ?>">
            <?php }
        }
        foreach ($query['curves'] ?? [] as $curve) { ?>
            <input type="hidden" name="curves[]" value="<?= escapeAccount($curve) ?>">
        <?php }
        foreach ($ranges as $type => $preset) { ?>
            <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($preset) ?>">
        <?php } ?>
        <label>Kalenderjahr
            <select name="uptime_year">
                <?php foreach ($overview['years'] as $option) { ?>
                    <option<?= $option === $uptimeYear ? ' selected' : '' ?>><?= $option ?></option>
                <?php } ?>
            </select>
        </label>
        <button type="submit">Anzeigen</button>
    </form>
    <?php if ($uptime === null) { ?>
        <p>Das Minutenarchiv ist für die Jahresübersicht nicht verfügbar.</p>
    <?php } else { ?>
        <p><strong><?= $uptime['availability'] === null ? 'Keine auswertbaren Zustände' : $this->metricText($uptime['availability'], '%') . ' verfügbar' ?></strong>
            · <?= $uptimeYear ?> · <?= $uptime['events'] ?> <?= $uptime['events'] === 1 ? 'Sperrphase' : 'Sperrphasen' ?></p>
        <p>Bekannter Zustand für <?= $this->metricText(100 * (1 - $uptime['counts']['missing'] / array_sum($uptime['counts'])), '%', 1) ?> des Jahres.
            <?php if ($uptime['last'] !== null) { ?>
                Letzter Messpunkt · <?= escapeAccount($profileTime->format($uptime['last'])) ?> · <?= UptimeBar::LABELS[$uptime['previous']] ?>
            <?php } ?>
        </p>
        <div class="uptime-chart" role="group" aria-label="Tageszustände <?= $uptimeYear ?>">
            <div class="uptime-month uptime-scale" aria-hidden="true">
                <span>Tag</span>
                <?php for ($index = 1; $index <= 31; $index++) { ?>
                    <span><?= $index === 1 || $index % 5 === 0 ? $index : '' ?></span>
                <?php } ?>
            </div>
            <?php foreach ($uptime['months'] as $month => $days) { ?>
                <div class="uptime-month">
                    <span><?= UptimeBar::MONTHS[$month] ?></span>
                    <?php foreach ($days as $day) {
                        $description = $day['date'] . ' · ' . $day['description'];
                        ?>
                        <span class="uptime-day <?= $day['kind'] ?>" role="img" aria-label="<?= $description ?>" title="<?= $description ?>"></span>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
        <ul class="uptime-legend">
            <li class="normal">Normalbetrieb</li>
            <li class="heating">Heizbetrieb</li>
            <li class="missing">Inaktiv / keine Daten</li>
            <li class="blocked">Stör- oder Alarmsperre</li>
        </ul>
        <output hidden></output>
        <details>
            <summary>Tagesdetails und Sperrzeiten</summary>
            <?php foreach ($uptime['months'] as $month => $days) { ?>
                <details>
                    <summary><?= UptimeBar::MONTHS[$month] ?> <?= $uptimeYear ?></summary>
                    <dl>
                        <?php foreach ($days as $day) { ?>
                            <div><dt><?= $day['date'] ?></dt><dd><?= $day['description'] ?></dd></div>
                        <?php } ?>
                    </dl>
                </details>
            <?php } ?>
        </details>
    <?php } ?>
</section>
