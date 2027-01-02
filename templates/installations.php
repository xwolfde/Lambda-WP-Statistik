<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($plants) || !isset($registry)) {
    exit;
}

function plantAttributes(array $values, bool $all = false): void {
    echo '<dl>';
    foreach (Installations::FIELDS as $key => $label) {
        if (!$all && in_array($key, ['name','timezone','label'], true)) {
            continue;
        }
        $value = $values[$key] ?? '';
        if (str_ends_with($key, '_present')) {
            $value = Installations::PRESENCE[$value] ?? 'Unbekannt';
        } elseif (str_ends_with($key, '_litres') && $value === '') {
            continue;
        }
        echo '<div><dt>' . $label . '</dt><dd>' . escapeAccount($value !== '' ? $value : 'Keine Angabe') . '</dd></div>';
    }
    foreach (ElectricityTariff::rows($values) as $rate) {
        echo '<div><dt>Strompreis · ' . escapeAccount(ElectricityTariff::label($rate['valid_from'] ?? ''))
            . '</dt><dd>' . escapeAccount(str_replace('.', ',', $rate['day_price'])) . ' ct/kWh</dd>';
        if (isset($rate['night_price'])) {
            echo '<dd>Nacht-/WP-Tarif · ' . escapeAccount(str_replace('.', ',', $rate['night_price']))
                . ' ct/kWh · ' . escapeAccount($rate['night_from'] . ' – ' . $rate['night_until']) . ' Uhr</dd>';
        }
        echo '</div>';
    }
    foreach ($values as $field => $watts) {
        if (preg_match('/^watts_([a-z]+)_(\d+)$/D', $field, $parts) && isset(EnergySplit::PARTS[$parts[1]])) {
            echo '<div><dt>' . EnergySplit::PARTS[$parts[1]][1] . ' ' . (int) $parts[2] . '</dt><dd>'
                . escapeAccount($watts) . ' W</dd></div>';
        }
    }
    echo '</dl>';
}

function plantForm(int $tenant, int $installation, int $device, int $revision, array $values, array $powerLabels = []): void {
    $retry = ($_POST['action'] ?? '') === 'save_installation'
        && ($_POST['tenant'] ?? '') === (string) $tenant && ($_POST['installation'] ?? '') === (string) $installation
        && ($_POST['device'] ?? '') === (string) $device && ($_POST['revision'] ?? '') === (string) $revision;
    $title = !$installation ? 'Anlage anlegen' : 'Angaben bearbeiten';
    echo '<details' . (!$installation || $retry ? ' open' : '') . '><summary>' . $title . '</summary>';
    form('save_installation', compact('tenant','installation','device','revision'));
    echo '<p>Die ersten drei Felder sind Pflicht. Für eine weitere Wärmepumpe lege bitte eine neue Anlage an.</p>';
    echo '<div class="plant-fields">';
    foreach (Installations::FIELDS as $key => $label) {
        if ($key === 'circuits') {
            echo '</div><details><summary>Modulbezeichnungen aus Trendlogs und eigene Angaben</summary>'
                . '<p>Diese Texte bleiben unabhängig von Anzahl und Volumen erhalten. Vorschläge aus dem Datenimport betreffen nur diese Bezeichnungen.</p><div class="plant-fields">';
        }
        $value = $values[$key] ?? '';
        if ($retry && is_string($_POST[$key] ?? null)) {
            $value = $_POST[$key];
        }
        $required = in_array($key, ['name','timezone','label'], true);
        $id = "plant-$tenant-$installation-$device-$key";
        $volume = str_ends_with($key, '_litres');
        echo '<div class="plant-field"><label for="' . $id . '">' . $label . '</label>';
        if (isset(Installations::HELP[$key])) {
            echo ' <button class="field-help" type="button" aria-label="Hilfe zu ' . $label . '" popovertarget="' . $id . '-help">i</button>'
                . '<div popover class="help-panel" id="' . $id . '-help" role="dialog" aria-label="' . $label . '">'
                . '<strong>' . $label . '</strong><p>' . escapeAccount(Installations::HELP[$key]) . '</p>'
                . '<button type="button" popovertarget="' . $id . '-help" popovertargetaction="hide">Schließen</button></div>';
        }
        if ($key === 'timezone') {
            timezoneSelect($id, $value);
        } elseif (str_ends_with($key, '_present')) {
            echo '<select name="' . $key . '" id="' . $id . '">';
            foreach (Installations::PRESENCE as $option => $text) {
                echo '<option value="' . $option . '"' . ($option === $value ? ' selected' : '') . '>' . $text . '</option>';
            }
            echo '</select>';
        } else {
            $type = $key === 'circuit_count' || $volume
                ? 'type="number" step="1" min="' . ($volume ? '1' : '0') . '" inputmode="numeric"'
                : 'type="text" maxlength="120"';
            echo '<input ' . $type . ' id="' . $id . '" name="' . $key . '" value="' . escapeAccount($value) . '"'
                . ($required ? ' required' : '')
                . ($volume ? ' placeholder="Optional bei Ja"' : '') . '>';
        }
        echo '</div>';
    }
    echo '</div></details><small>Unbekannte Angaben können leer bleiben. Die Info-Schaltflächen erklären, wo du die Angaben findest.</small>';
    $history = ElectricityTariff::rows($retry ? $_POST : $values);
    if (!$history || !empty($history[array_key_last($history)]['valid_from'])
        || ($history[array_key_last($history)]['day_price'] ?? '') !== '') {
        $history[] = [];
    }
    ?>
    <details<?= $retry ? ' open' : '' ?> class="tariffs">
        <summary>Stromkosten und Tarifzeiten</summary>
        <p>Jeder Tarif gilt ab dem angegebenen Datum um 00:00 Uhr in der Zeitzone der Anlage bis zum nächsten Wechsel. Ein Tarif ohne Datum gilt vor dem ersten Wechsel. Ohne passenden Tarif bleiben die Kosten offen. Der Grundpreis ist nicht enthalten.</p>
        <p>Für einen Preiswechsel fülle einen weiteren Abschnitt aus. Das optionale Zeitfenster gilt täglich, auch über Mitternacht. Ab der Endzeit gilt wieder der Normalpreis.</p>
        <?php foreach ($history as $i => $rates) {
            $suffix = $i ? '_' . $i : '';
            ?>
            <fieldset>
                <legend>Stromtarif <?= $i + 1 ?></legend>
                <div class="plant-fields">
                    <label>Gültig ab <input type="date" name="valid_from<?= $suffix ?>" value="<?= escapeAccount($rates['valid_from'] ?? '') ?>"></label>
                    <label>Normalpreis (ct/kWh)
                        <input name="day_price<?= $suffix ?>" inputmode="decimal" placeholder="z. B. 32,50" value="<?= escapeAccount($rates['day_price'] ?? '') ?>">
                    </label>
                </div>
                <label><input type="checkbox" name="dual_rate<?= $suffix ?>" value="yes"<?= ($rates['dual_rate'] ?? '') === 'yes' ? ' checked' : '' ?>> Abweichenden Nacht- oder WP-Tarif verwenden</label>
                <div class="plant-fields">
                    <label>Nacht- oder WP-Preis (ct/kWh)
                        <input name="night_price<?= $suffix ?>" inputmode="decimal" placeholder="z. B. 22,80" value="<?= escapeAccount($rates['night_price'] ?? '') ?>">
                    </label>
                    <label>Beginn <input type="time" name="night_from<?= $suffix ?>" value="<?= escapeAccount($rates['night_from'] ?? '') ?>"></label>
                    <label>Ende <input type="time" name="night_until<?= $suffix ?>" value="<?= escapeAccount($rates['night_until'] ?? '') ?>"></label>
                </div>
                <label><input type="checkbox" name="remove_rate<?= $suffix ?>" value="yes"<?= isset($rates['remove_rate']) ? ' checked' : '' ?>> Tarif beim Speichern entfernen</label>
            </fieldset>
        <?php } ?>
        <button type="button" hidden data-add-tariff>Weiteren Tarif hinzufügen</button>
    </details>
    <?php
    echo '<details' . ($retry ? ' open' : '') . '><summary>Elektrische Leistungen für die Verbrauchsschätzung</summary>'
        . '<p>Trage die mittlere elektrische Aufnahme im Betrieb in Watt ein. Nutze eigene Messungen oder passende Angaben aus dem Datenblatt. Bei regelbaren Geräten kann die maximale Leistung den Verbrauch stark überschätzen. Unbekannte Werte leer lassen.</p>'
        . '<p>Jeden Verbraucher nur einmal angeben. Prüfe im Hydraulikplan, ob mehrere Ausgänge dieselbe Pumpe schalten. Beim externen Wärmeerzeuger zählt nur der elektrische Anteil. Die Angaben gelten auch für frühere Zeiträume.</p><div class="plant-fields">';
    foreach ($powerLabels ?: EnergySplit::labels() as $field => $label) {
        $value = $retry ? ($_POST[$field] ?? '') : ($values[$field] ?? '');
        echo '<label>' . $label . ' (W)<input type="number" step="0.01" min="0.01" max="1000000" inputmode="decimal" name="'
            . $field . '" value="' . escapeAccount(is_string($value) ? $value : '') . '"></label>';
    }
    echo '</div></details>';
    submit($device ? 'Änderungen speichern' : $title);
    if ($device) {
        echo '<h4>Kurvenauswahl aus oszisettings.csv</h4>'
            . '<p>Speichere Änderungen an den Anlagendaten zuerst. Der separate Upload öffnet eine Vorschau im Datenimport und verändert keine Anlagendaten.</p>';
        form('upload_oszi', ['destination'=>$tenant . ':' . $device], true);
        echo '<label>oszisettings.csv (bis 64 KiB)<input type="file" name="oszi" accept=".csv" required></label>';
        submit('Kurvenauswahl prüfen');
    }
    echo '</details>';
}
?>
<h1>Anlagen</h1>
<nav class="subtabs" aria-label="Bereiche der Anlagenverwaltung">
    <?php foreach ($plantTabs as $key => $label) { ?>
        <a href="./?page=installations&amp;tab=<?= $key ?>"<?= $plantTab === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
    <?php } ?>
</nav>
<?php
if ($imports) {
    require __DIR__ . '/imports.php';
    return;
}
if ($plantTab === 'mine') {
    echo '<p>Hier erfasst du die Wärmepumpen für die Auswertung. Änderungen wirken sich nur auf diese Anwendung aus.</p>';
}
if (!isset($inventory)) {
    return;
}
if (!$memberships) {
    echo '<p>Dein Konto ist keinem aktiven Mandanten zugeordnet.</p>';
    return;
}
if (isset($_SESSION['plant_deleted'])) {
    echo '<p role="status">' . escapeAccount($_SESSION['plant_deleted']) . '</p>';
    unset($_SESSION['plant_deleted']);
}
if (!empty($_SESSION['plant_saved'])) {
    echo $_SESSION['plant_saved'] === 'import'
        ? '<p role="status">Die Anlagendaten wurden als neue Anlage importiert.</p>'
        : '<p role="status">Die Anlagendaten wurden gespeichert.</p>';
    unset($_SESSION['plant_saved']);
}
foreach ($memberships as $membership) {
    $tenantId = $membership['id'];
    $write = $membership['role_key'] === 'admin';
    if ($plantTab === 'new' && !$write) {
        continue;
    }
    echo '<section><h2>' . escapeAccount($membership['name']) . '</h2>';
    if ($plantTab === 'new') {
        echo '<details><summary>Anlagendaten importieren</summary>'
            . '<p>Der Import legt eine neue Anlage mit den gespeicherten Angaben, Stromtarifen und Leistungen an. Bestehende Anlagen bleiben unverändert.</p>';
        form('import_installation', ['tenant'=>$tenantId], true);
        echo '<label>Anlagenexport (CSV oder JSON, bis 256 KiB)<input type="file" name="installation_file" accept=".csv,.json,text/csv,application/json" required></label>';
        submit('Als neue Anlage importieren');
        echo '</details>';
        plantForm($tenantId, 0, 0, 0, ['timezone' => 'Europe/Berlin', 'label' => 'Wärmepumpe']);
        echo '</section>';
        continue;
    }
    if (empty($inventory[$tenantId])) {
        echo '<p>Noch keine Anlage erfasst.</p>';
        if ($write && $plantTab === 'mine') {
            echo '<a href="./?page=installations&amp;tab=new">Neue Anlage</a>';
        }
    }
    foreach ($inventory[$tenantId] ?? [] as $plantId => $plant) {
        echo '<article id="plant-' . $tenantId . '-' . $plantId . '"><h3>' . escapeAccount($plant['name']) . '</h3>';
        if ($plantTab === 'history') {
            echo '<details><summary>Änderungshistorie (' . $plant['revision'] . ')</summary>';
            foreach ($registry->history($tenantId, $plantId) as $entry) {
                $snapshot = json_decode($entry['snapshot'], true, 16, JSON_THROW_ON_ERROR);
                echo '<details><summary>' . escapeAccount($snapshot['label']) . ' · Stand ' . $entry['revision']
                    . ' · ' . $profileTime->database($entry['changed_utc'])
                    . match ($entry['origin']) { 'trendlog'=>' · Trendlog-Vorschlag', 'import'=>' · Anlagenimport', default=>'' } . '</summary>';
                plantAttributes($snapshot, true);
                echo '</details>';
            }
            echo '</details>';
            echo '</article>';
            continue;
        }
        echo '<p>Zeitzone · ' . escapeAccount($plant['timezone']) . '</p>';
        foreach ($plant['devices'] as $deviceId => $device) {
            echo '<h4>' . escapeAccount($device['label']) . '</h4>';
            PlantDiagram::render($plant['name'], $plant['diagram_token'], $device);
            if ($write) {
                $diagramFields = ['tenant'=>$tenantId,'installation'=>$plantId,'diagram_token'=>$plant['diagram_token'] ?? ''];
                echo '<details><summary>Schemabild ändern</summary>';
                form('upload_diagram', $diagramFields, true);
                echo '<label>Eigene Grafik (PNG oder JPEG, bis 2 MiB und 2560 × 2560 Pixel)'
                    . '<input type="file" name="diagram" accept="image/png,image/jpeg" required></label>';
                submit($plant['diagram_token'] ? 'Eigene Grafik ersetzen' : 'Eigene Grafik hochladen');
                if ($plant['diagram_token']) {
                    form('reset_diagram', $diagramFields);
                    submit('Eigene Grafik entfernen und automatisches Schemabild anzeigen');
                }
                echo '</details>';
            }
            plantAttributes($device);
            if (in_array($membership['role_key'], ['admin','editor'], true)) {
                echo '<p><a href="./?page=installations&amp;tab=imports&amp;destination=' . $tenantId . ':' . $deviceId
                    . '" aria-label="Datenimport für ' . escapeAccount($plant['name'] . ' · ' . $device['label']) . '">Datenimport</a></p>';
            }
            if ($write) {
                plantForm($tenantId, $plantId, $deviceId, $plant['revision'], $device,
                    $registry->powerLabels($tenantId, $deviceId) + Installations::savedPowerLabels($device));
                form('export_installation', ['tenant'=>$tenantId,'installation'=>$plantId,'device'=>$deviceId]);
                echo '<small>Aktuelle Angaben einschließlich Stromtarifen und Leistungen, ohne Grafik und Messdaten.</small>';
                echo '<div class="plant-export"><label><span class="screen-reader-text">Exportformat</span><select name="export_format"><option value="csv">CSV</option>'
                    . '<option value="json">JSON</option></select></label>'
                    . '<button type="submit">Anlagendaten exportieren</button></div></form>';
            }
        }
        if ($write) {
            $retry = ($_POST['action'] ?? '') === 'delete_installation' && (int) ($_POST['tenant'] ?? 0) === $tenantId
                && (int) ($_POST['installation'] ?? 0) === $plantId;
            echo '<details' . ($retry ? ' open' : '') . '><summary>Anlage löschen</summary>';
            form('delete_installation', ['tenant'=>$tenantId, 'installation'=>$plantId, 'revision'=>$plant['revision']]);
            echo '<p>Du löschst <strong>' . escapeAccount($plant['name']) . ' (ID ' . $plantId . ')</strong> endgültig. '
                . 'Alle zugehörigen Wärmepumpen, Messdaten, Importdateien, Einstellungen und früheren Stände werden entfernt. '
                . 'Das betrifft auch die zugehörigen Widgets, leere Ansichten und Freigaben aller Benutzer.</p>';
            field('confirm_name', 'Gib zur Bestätigung den Anlagennamen ein');
            echo '<label><input type="checkbox" name="confirm" value="yes" required> Ich bestätige die endgültige Löschung.</label>';
            submit('Anlage endgültig löschen');
            echo '</details>';
        }
        echo '</article>';
    }
    echo '</section>';
}
