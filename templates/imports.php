<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($imports)) {
    exit;
}
?>
<h2>Datenimport</h2>
<?php if (empty($targets)) { ?>
    <p>Zum Importieren benötigst du eine <a href="./?page=installations<?= isset($plantTabs['new']) ? '&amp;tab=new' : '' ?>">Anlage mit Wärmepumpe</a> und die Rolle Bearbeiten oder Administration im Mandanten.</p>
<?php } else { ?>
    <p>Wähle die Wärmepumpe, von der alle Dateien stammen. Die Zeitangaben werden in der Zeitzone der Anlage gelesen.</p>
    <?php form('upload_logs', [], true); ?>
    <label>Mandant · Anlage · Wärmepumpe
        <select name="destination" required>
            <option value="">Bitte wählen</option>
            <?php foreach ($targets as $id => $option) { ?>
                <option value="<?= escapeAccount($id) ?>"<?= $id === $selected ? ' selected' : '' ?>><?= escapeAccount($option['title']) ?></option>
            <?php } ?>
        </select>
    </label>
    <label>Tageslog (.log, bis 4 MiB) oder ZIP (bis 64 MiB)
        <input type="file" name="logs" accept=".log,.zip" required>
    </label>
    <p>Das ZIP darf Lambda-Tageslogs (.log), Ordner und eine optionale oszisettings.csv bis 64 KiB enthalten.
        Die Kurvendatei wird mit den Logspalten abgeglichen. Die Vorschau verändert weder Anlagendaten noch bestehende Ansichten.
        Maximal 1024 Einträge und 512 MiB entpackt.</p>
    <?php submit('Trendlogs importieren'); ?>
    <?php if ($report && isset($targets[$selected])) { ?>
        <p role="status"><?= escapeAccount($report) ?></p>
        <?php if ($curveLink) { ?>
            <a href="./?<?= escapeAccount(http_build_query($curveLink)) ?>#temperatures">Neue Kurvenansicht öffnen</a>
        <?php } ?>
    <?php } ?>
    <?php if (isset($preview)) {
        require __DIR__ . '/oszi-preview.php';
    } ?>
    <h2>Konfigurationsvorschläge</h2>
    <p>Die Modulnamen stammen aus allen importierten Kopfzeilen. Prüfe, welche Komponenten tatsächlich verbaut sind. Eine Modulnummer gibt keine Stückzahl an.</p>
    <?php foreach ($targets as $id => $option) {
        [$modules, $values] = $service->suggestions($option['tenant'], $option['device']);
        ?>
        <details<?= $id === $selected ? ' open' : '' ?>>
            <summary><?= escapeAccount($option['title']) ?></summary>
            <?php if (!$modules) { ?>
                <p>Noch keine auswertbaren Trendlogs.</p>
            <?php } else { ?>
                <ul>
                    <?php foreach ($modules as $module) { ?>
                        <li><?= escapeAccount($module) ?></li>
                    <?php } ?>
                </ul>
                <?php
                $changes = array_diff_assoc($values, $option['current']);
                if (!$changes) {
                    echo '<p>Keine neuen Vorschläge.</p>';
                } else {
                    if ($option['admin']) {
                        form('apply_suggestions', ['destination'=>$id, 'revision'=>$option['revision']]);
                    }
                    foreach ($changes as $key => $value) {
                        $current = $option['current'][$key] ?? '';
                        echo '<label>';
                        if ($option['admin']) {
                            echo '<input type="checkbox" name="' . $key . '" value="' . escapeAccount($value) . '"> ';
                        }
                        echo escapeAccount(Installations::FIELDS[$key]) . ' · bisher '
                            . escapeAccount($current === '' ? 'leer' : $current) . ' → ' . escapeAccount($value) . '</label>';
                    }
                    if ($option['admin']) {
                        submit('Ausgewählte Angaben übernehmen');
                    } else {
                        echo '<p>Nur Anlagenbesitzer können Vorschläge übernehmen.</p>';
                    }
                }
            } ?>
        </details>
    <?php } ?>
<?php } ?>
