<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($user['system_admin'])) {
    exit;
}
form('save_website', ['revision' => $settings['revision']], true);
?>
<h2>Titel und Logo</h2>
<p>Die Einstellungen gelten für alle Mandanten und die öffentlichen Seiten.</p>
<label>Seitentitel
    <input type="text" name="title" maxlength="120" value="<?= escapeAccount($settings['title'] ?? '') ?>"
           placeholder="<?= escapeAccount($config->title) ?>" aria-describedby="title-help">
</label>
<small id="title-help">Leer lassen, um „<?= escapeAccount($config->title) ?>“ zu verwenden.</small>
<fieldset>
    <legend>Logo</legend>
    <img src="<?= escapeAccount($logoUrl) ?>" alt="Aktuelles Logo">
    <label>Neues Logo auswählen
        <input type="file" name="logo" accept="image/png" aria-describedby="logo-help">
    </label>
    <small id="logo-help">PNG, höchstens 512 KiB und 1024 × 1024 Pixel. Ohne Datei bleibt das bisherige Logo erhalten.</small>
    <?php if ($settings['custom_logo']) { ?>
        <label><input type="checkbox" name="logo_action" value="reset"> Xwolf-Standardlogo wiederherstellen</label>
    <?php } ?>
</fieldset>
<?php submit('Titel und Logo speichern'); ?>
<h2>Öffentliche Seiten</h2>
<p>Diese Texte sind ohne Anmeldung sichtbar. Prüfe die Vorlagen und ersetze alle Platzhalter vor der Veröffentlichung. Änderungen werden sofort sichtbar.</p>
<?php foreach ($pages as $key => $entry) {
    if (!isset(SitePages::TITLES[$key])) {
        continue;
    }
    $failed = $error && ($_POST['action'] ?? '') === 'save_page' && ($_POST['slug'] ?? '') === $key;
    ?>
    <details id="edit-<?= $key ?>"<?= $failed ? ' open' : '' ?>>
        <summary><?= SitePages::TITLES[$key] ?> bearbeiten</summary>
        <?php form('save_page', ['slug' => $key, 'revision' => $entry['revision']]); ?>
        <label>Seitentext ohne HTML
            <textarea name="content" rows="15" maxlength="15000" required><?= escapeAccount($entry['content']) ?></textarea>
        </label>
        <a href="./?page=<?= $key ?>">Veröffentlichte Seite anzeigen</a>
        <?php submit('Speichern und veröffentlichen'); ?>
    </details>
<?php } ?>
