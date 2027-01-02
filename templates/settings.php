<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($user['system_admin'])) {
    exit;
}
?>
<h1>Einstellungen</h1>
<nav class="subtabs" aria-label="Bereiche der Einstellungen">
    <?php foreach (SettingsTabs::LABELS as $key => $label) { ?>
        <a href="./?page=settings&amp;tab=<?= $key ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
    <?php } ?>
</nav>
<?php
if (!empty($_SESSION['settings_saved'])) {
    unset($_SESSION['settings_saved']);
    echo '<p role="status">Die Einstellungen wurden gespeichert.</p>';
}
if ($tab !== 'general') {
    require __DIR__ . '/' . SettingsTabs::TEMPLATES[$tab];
    return;
}
form('save_settings', ['revision' => $settings['revision']]);
?>
<h2>Dashboard</h2>
<label>Standardzeitraum
    <select name="default_period" aria-describedby="default-period-help">
        <?php foreach (Dashboard::presets() as $period => $label) { ?>
            <option value="<?= $period ?>"<?= $settings['default_period'] === $period ? ' selected' : '' ?>><?= $label ?></option>
        <?php } ?>
    </select>
</label>
<small id="default-period-help">Gilt für alle Konten beim Öffnen des Dashboards ohne Zeitraumauswahl. Bei Jahr und Heizperiode wird der jüngste verfügbare Zeitraum angezeigt.</small>
<label>Maximum der Arbeitszahl-Skala
    <input type="number" min="1" max="100" step="1" required name="scop_max"
           value="<?= (int) $settings['scop_max'] ?>" aria-describedby="scop-help">
</label>
<small id="scop-help">Standard ist <?= SiteSettings::DEFAULT_SCOP_MAX ?>. Der Wert legt das Ende des Halbkreises für alle Anlagen fest. Höhere Arbeitszahlen werden weiterhin als Zahl angezeigt.</small>
<h2>Heizperiode</h2>
<label>Aufeinanderfolgende Tage für Beginn und Ende
    <input type="number" min="1" max="<?= HeatingSeasons::MAX_DAYS ?>" step="1" required name="season_days"
           value="<?= (int) $settings['season_days'] ?>" aria-describedby="season-days-help">
</label>
<small id="season-days-help">Standard sind <?= HeatingSeasons::DEFAULT_DAYS ?> Tage. So viele aufeinanderfolgende Heiztage bestätigen den Beginn.
    Ebenso viele vollständig erfasste Tage ohne Heizung bestätigen das Ende. Die Einstellung gilt für alle Anlagen und wird auch auf frühere Zeiträume angewendet.</small>
<?php
submit('Einstellungen speichern');
