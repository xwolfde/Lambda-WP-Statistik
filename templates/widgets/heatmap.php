<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($heatmap, $sensor, $result)) {
    exit;
}
?>
<section class="widget heatmap" id="heatmap" data-widget="heatmap" data-width="<?= $width ?>" aria-labelledby="heatmap-title">
    <?php $this->widgetTools('heatmap', $metrics); ?>
    <h2 id="heatmap-title">Temperatur-Heatmap</h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if (empty($guestMode)) { ?>
    <details class="curve-picker"<?= !$heatmap ? ' open' : '' ?>>
        <summary>Temperatur auswählen · <?= escapeAccount(TemperatureMap::SENSORS[$sensor]) ?></summary>
    <form method="get" action="./#heatmap" class="heatmap-filter">
        <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
        <?php foreach ($query['curves'] ?? [] as $curve) { ?>
            <input type="hidden" name="curves[]" value="<?= escapeAccount($curve) ?>">
        <?php } ?>
        <?php foreach ($query as $field => $value) {
            if ($field !== 'sensor' && is_string($value)) { ?>
                <input type="hidden" name="<?= escapeAccount($field) ?>" value="<?= escapeAccount($value) ?>">
            <?php }
        }
        foreach ($ranges as $type => $preset) { ?>
            <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($preset) ?>">
        <?php } ?>
        <div class="curve-options" role="radiogroup" aria-label="Temperatur">
            <?php foreach (TemperatureMap::SENSORS as $channel => $label) {
                if (!isset($heatAvailable[$channel])) {
                    $reason = 'Keine Werte vorhanden';
                    require __DIR__ . '/unavailable.php';
                    continue;
                } ?>
                <label><input type="radio" name="sensor" value="<?= $channel ?>"<?= $sensor === $channel ? ' checked' : '' ?> required>
                    <?= escapeAccount($label) ?></label>
            <?php } ?>
        </div>
        <button type="submit"<?= !$heatAvailable ? ' disabled' : '' ?>>Anzeigen</button>
    </form>
    </details>
    <?php } else { ?>
        <p><?= escapeAccount(TemperatureMap::SENSORS[$sensor]) ?></p>
    <?php } ?>
    <?php if (!$heatmap) { ?>
        <p>Für diesen Sensor liegen im gewählten Zeitraum keine gültigen Messwerte vor.</p>
    <?php } else { ?>
        <div class="heatmap-legend">
            <div class="heat-scale">
                <div class="heat-strip" aria-hidden="true">
                    <?php for ($i = 0; $i <= 62; $i++) { ?><i class="shade-<?= $i ?>"></i><?php } ?>
                </div>
                <div class="heat-ticks"><span>≤ −20 °C</span><span>0 °C</span><span>20 °C</span><span>≥ 40 °C</span></div>
            </div>
            <i class="shade-empty" aria-hidden="true"></i> Ohne Messwert
            <button type="button" aria-controls="heatmap-grid" hidden>Wertetabelle</button>
        </div>
        <p id="heatmap-hint">Spalten zeigen die Uhrzeit, Zeilen <?= $heatmap['step'] === 1 ? 'einzelne Tage' : 'Abschnitte von bis zu ' . $heatmap['step'] . ' Tagen' ?>. <span hidden>Feld berühren oder mit Maus und Pfeiltasten erkunden.</span></p>
        <output aria-live="polite"></output>
        <div class="heatmap-scroll">
            <table id="heatmap-grid" aria-describedby="heatmap-hint" aria-label="<?= escapeAccount(TemperatureMap::SENSORS[$sensor]) ?> in Grad Celsius">
                <thead><tr><th scope="col">Datum</th>
                    <?php for ($h = 0; $h < 24; $h++) { ?><th scope="col"><?= sprintf('%02d', $h) ?></th><?php } ?>
                </tr></thead>
                <tbody>
                    <?php foreach ($heatmap['labels'] as $index => $day) { ?>
                        <tr><th scope="row"><?= escapeAccount($day) ?></th>
                            <?php for ($h = 0; $h < 24; $h++) {
                                $cell = $heatmap['cells'][$index][$h] ?? null;
                                $shade = 'empty';
                                $text = '–';
                                $detail = 'Ohne Messwert';
                                if ($cell) {
                                    $shade = $this->shade($cell['value']);
                                    $text = $this->metricText($cell['value']);
                                    $detail = $text . ' °C · ' . $this->metricText($cell['seconds'] / 60, 'min', 0) . ' erfasst';
                                }
                                ?>
                                <td class="shade-<?= $shade ?>" aria-label="<?= escapeAccount($detail) ?>"><span><?= $text ?></span></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
