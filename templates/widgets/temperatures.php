<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($overview)) {
    exit;
}
$data = $result['temperatures'];
$sensors = $curves;
$missing = $curveOptions;
foreach ($data['points'] as $i => $point) {
    $data['points'][$i] += $extraValues[$i] ?? [];
    foreach ($missing as $id => $label) {
        if (isset($data['points'][$i][$id])) {
            unset($missing[$id]);
        }
    }
}
$sensors = array_diff_key($sensors, $missing);
$curveIndex = 0;
?>
<section class="widget temperatures" id="temperatures" data-widget="temperatures" data-width="<?= $width ?>" aria-labelledby="temperature-title">
    <?php $this->widgetTools('temperatures', $metrics); ?>
    <h2 id="temperature-title">Temperaturverlauf <span>°C</span></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if (empty($guestMode)) { ?>
    <details class="curve-picker">
        <summary>Temperaturen auswählen (<?= count($sensors) ?>)</summary>
        <form method="get" action="./#temperatures">
            <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
            <?php foreach ($query as $field => $value) {
                if (is_string($value)) { ?>
                    <input type="hidden" name="<?= escapeAccount($field) ?>" value="<?= escapeAccount($value) ?>">
                <?php }
            }
            foreach ($ranges as $type => $choice) { ?>
                <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($choice) ?>">
            <?php } ?>
            <div class="curve-options">
                <?php foreach ($curveOptions as $id => $label) {
                    if (isset($missing[$id])) {
                        $reason = $archiveMissing && !isset(TemperatureMap::SENSORS[$id])
                            ? 'Minutenarchiv nicht verfügbar' : 'Keine Werte vorhanden';
                        require __DIR__ . '/unavailable.php';
                        continue;
                    } ?>
                    <label><input type="checkbox" name="curves[]" value="<?= escapeAccount($id) ?>"<?= isset($sensors[$id]) ? ' checked' : '' ?>>
                        <?= escapeAccount($label) ?></label>
                <?php } ?>
            </div>
            <button type="submit"<?= count($missing) === count($curveOptions) ? ' disabled' : '' ?>>Auswahl anzeigen</button>
            <a href="./?<?= escapeAccount(http_build_query(['view'=>$viewKey] + array_diff_key($query, ['curves'=>true]))) ?>#temperatures"><?= isset($view['oszi']) ? 'Auswahl aus oszisettings.csv wiederherstellen' : 'Standard wiederherstellen' ?></a>
        </form>
    </details>
    <?php } ?>
    <?php if ($archiveMissing) { ?>
        <p>Für zusätzliche Temperaturkanäle wird das Minutenarchiv benötigt. Es ist derzeit nicht verfügbar.</p>
    <?php } ?>
    <?php if (!$sensors) { ?>
        <p>Bitte wähle andere Temperaturen oder einen anderen Zeitraum.</p>
    <?php } else { ?>
        <div class="temperature-controls">
            <ul>
                <?php foreach ($sensors as $id => $label) {
                    $style = $id;
                    if (!isset(TemperatureSeries::DEFAULTS[$id])) {
                        $style = 'curve-' . ($curveIndex % 6) . ' pattern-' . (intdiv($curveIndex, 6) % 3);
                        $curveIndex++;
                    }
                    ?>
                    <li class="<?= $style ?>"><?= escapeAccount($label) ?></li>
                <?php } ?>
            </ul>
            <div class="view-switch" hidden>
                <button type="button" aria-controls="temperature-plot" aria-pressed="true">Diagramm</button>
                <button type="button" aria-controls="temperature-list" aria-pressed="false">Tabelle</button>
            </div>
        </div>
        <p id="temperature-description"><?= $data['step'] === 1 ? 'Stundenmittel' : 'Mittelwerte je ' . $data['step'] . ' Stunden' ?>
            · <?= escapeAccount($intervals[0]['from']) ?> bis <?= escapeAccount(end($intervals)['until']) ?></p>
        <div id="temperature-plot"<?= $data['dateOnly'] ? ' data-date-only' : '' ?> hidden>
            <svg role="img" aria-label="Temperaturen in Grad Celsius" aria-describedby="temperature-description temperature-help" tabindex="0"></svg>
            <div class="temperature-tip" hidden aria-live="polite"></div>
            <p id="temperature-help">Werte mit Maus, Touch oder Pfeiltasten anzeigen. Esc schließt die Anzeige. Punkte ohne Verbindung zeigen auch unvollständige Messabschnitte.</p>
        </div>
        <div id="temperature-list" role="region" aria-label="Temperaturwerte" tabindex="0">
            <table>
                <caption>Temperaturen in °C · * teilweise erfasst</caption>
                <thead><tr><th scope="col">Beginn</th>
                    <?php foreach ($sensors as $label) { ?><th scope="col"><?= $label ?></th><?php } ?>
                </tr></thead>
                <tbody>
                <?php foreach ($data['points'] as $point) { ?>
                    <tr><th scope="row"><?= escapeAccount($point['time']) ?></th>
                        <?php foreach ($sensors as $key => $label) {
                            $value = isset($point[$key]) ? (float) $point[$key] : null;
                            $partial = $value !== null && $point[$key . '_s'] < $point['seconds'];
                            ?>
                            <td data-value="<?= $value ?? '' ?>"><?= $this->metricText($value) ?><?= $partial ? ' *' : '' ?></td>
                        <?php } ?>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
