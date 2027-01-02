<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($preview, $targets[$selected], $curveUpload['token'])) {
    exit;
}
$canSave = !empty($targets[$selected]['admin']) && $preview['curves'];
?>
<section class="oszi-preview" aria-labelledby="oszi-title">
    <h2 id="oszi-title">Kurvenvorschau · oszisettings.csv</h2>
    <p><?= escapeAccount($targets[$selected]['title']) ?></p>
    <p>Die Datei beschreibt die Anzeige am Regler. Die Messzeiten beziehen sich auf die sieben Tage bis zur letzten importierten Stunde.
        Die Anwendung verwendet eigene Diagrammfarben, weil das Farbformat des Reglers nicht bestätigt ist.</p>
    <?php if ($canSave) {
        form('save_oszi', ['destination'=>$selected,'preview'=>$curveUpload['token']]);
    } ?>
    <ol>
        <?php foreach ($preview['slots'] as $number => $slot) { ?>
            <li>
                <?php if ($canSave && isset($preview['curves'][$number])) { ?>
                    <label><input type="checkbox" name="slot_<?= $number ?>" value="yes" checked>
                        <?= escapeAccount($slot['name']) ?></label>
                <?php } elseif ($slot['name'] !== '') { ?>
                    <?= escapeAccount($slot['name']) ?>
                <?php } ?>
                <small><?= escapeAccount($slot['message']) ?></small>
                <?php if (isset($preview['curves'][$number])) { ?>
                    <small><?= isset($coverage[$number]) ? number_format($coverage[$number], 0, ',', '.') . ' gültige Messminuten' : 'Messwerte nicht prüfbar' ?></small>
                <?php } ?>
            </li>
        <?php } ?>
    </ol>
    <?php if ($preview['curves']) {
        $params = ['view'=>$preview['chartView'], 'series'=>$preview['series'], 'curves'=>array_column($preview['curves'], 'key')];
        ?>
        <?php if ($preview['chartView']) { ?>
            <a href="./?<?= escapeAccount(http_build_query($params)) ?>#temperatures">Alle erkannten Temperaturen im Dashboard prüfen</a>
        <?php } ?>
        <?php foreach ($preview['previous'] as $slug => $existing) {
            $changed = [];
            foreach ($preview['curves'] + $existing['oszi'] as $number => $curve) {
                if (($preview['curves'][$number] ?? null) != ($existing['oszi'][$number] ?? null)) {
                    $changed[] = $number;
                }
            }
            ?>
            <p>Vergleich mit <a href="./?<?= escapeAccount(http_build_query(['view'=>$slug,'series'=>$preview['series']])) ?>#temperatures"><?= escapeAccount($existing['title']) ?></a>
                · <?= $changed ? 'Unterschiede auf Platz ' . implode(', ', $changed) : 'Gleiche Kurven und Farben' ?></p>
        <?php } ?>
    <?php } else { ?>
        <p>Keine eindeutig zugeordneten Temperaturkurven. Importiere gegebenenfalls zuerst die Tageslogs dieser Wärmepumpe.</p>
    <?php } ?>
    <?php if ($canSave) { ?>
        <label>Name der neuen Ansicht <input name="new_title" maxlength="120" required placeholder="Meine Reglerkurven"></label>
        <small>Die markierten Temperaturen werden in der Reihenfolge der Datei übernommen. Vorhandene Ansichten bleiben erhalten.</small>
        <?php submit('Als neue Ansicht speichern'); ?>
    <?php } ?>
</section>
