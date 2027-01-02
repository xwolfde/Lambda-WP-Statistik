<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($canManageViews)) {
    exit;
}
?>
<h2>Ansichten verwalten</h2>
<?php if (empty($devices)) { ?>
    <p>Für die Ansichtenverwaltung werden importierte Stundenwerte benötigt.</p>
    <?php return;
}
if (!empty($_SESSION['view_saved'])) {
    unset($_SESSION['view_saved']);
    echo '<p role="status">Die Änderung wurde gespeichert.</p>';
}
$identity = ['view_series'=>$selected,'view'=>$viewKey,'revision'=>$view['revision'],'view_id'=>$view['id']];
?>
<form method="get">
    <input type="hidden" name="page" value="<?= $editing ? 'settings' : 'account' ?>">
    <input type="hidden" name="tab" value="views">
    <label>Wärmepumpe
        <select name="series">
            <?php foreach ($devices as $id => $option) { ?>
                <option value="<?= escapeAccount($id) ?>"<?= $selected === $id ? ' selected' : '' ?>><?= escapeAccount(implode(' · ', [$option['tenant'],$option['plant'],$option['label']])) ?></option>
            <?php } ?>
        </select>
    </label>
    <label>Ansicht
        <select name="view">
            <?php foreach ($views as $id => $item) { ?>
                <option value="<?= escapeAccount($id) ?>"<?= $viewKey === $id ? ' selected' : '' ?>><?= escapeAccount($item['title']) ?></option>
            <?php } ?>
        </select>
    </label>
    <button>Auswahl öffnen</button>
</form>
<section class="view-editor">
    <h3><?= escapeAccount($view['title']) ?></h3>
    <a href="./?<?= escapeAccount(http_build_query(['view'=>$viewKey,'series'=>$selected])) ?>">Im Dashboard anzeigen</a>
    <p>Setze einen Haken, um ein Widget in dieser Ansicht anzuzeigen. Entferne ihn zum Ausblenden. Mindestens ein Widget muss sichtbar bleiben. Die Pfeile ändern die Reihenfolge. Mit „Ansicht speichern“ übernimmst du die Auswahl für dein Konto und die gewählte Wärmepumpe.</p>
    <?php form('save_view', $identity); ?>
    <?php if (!$view['system']) { ?>
        <label>Name <input name="title" maxlength="120" value="<?= escapeAccount($view['title']) ?>"></label>
    <?php } ?>
    <div class="view-options">
        <?php foreach ($view['options'] as $type => $width) { ?>
            <div data-widget="<?= $type ?>">
                <label>
                    <input type="checkbox" name="visible_<?= $type ?>" value="yes"<?= isset($view['layout'][$type]) ? ' checked' : '' ?>>
                    <?= escapeAccount(Widget::editorTitle($type)) ?>
                </label>
                <select aria-label="Breite für <?= escapeAccount(DashboardViews::WIDGETS[$type]) ?>" name="width_<?= $type ?>">
                    <?php foreach (DashboardViews::widths($type) as $span) { ?>
                        <option value="<?= $span ?>"<?= $span === $width ? ' selected' : '' ?>><?= $span === 4 ? '⅓' : ($span * 100 / 12) . ' %' ?></option>
                    <?php } ?>
                </select>
                <?php foreach (['up'=>'nach oben', 'down'=>'nach unten'] as $direction => $text) { ?>
                    <button type="button" hidden data-move="<?= $direction ?>" aria-label="<?= escapeAccount(DashboardViews::WIDGETS[$type]) ?> <?= $text ?>"><?= $direction === 'up' ? '↑' : '↓' ?></button>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
    <button name="mode" value="save">Ansicht speichern</button>
    <label>Neue Ansicht <input name="new_title" maxlength="120" placeholder="Name der Kopie"></label>
    <button name="mode" value="copy">Als Kopie anlegen</button>
    </form>
    <?php if ($view['id']) {
        form('save_view', $identity + ['mode'=>'remove']);
        ?>
        <label><input type="checkbox" name="confirm" value="yes" required> Änderung bestätigen</label>
        <?php submit($view['system'] ? 'Auf Vorgabe zurücksetzen' : 'Eigene Ansicht löschen'); ?>
    <?php } ?>
</section>

<section class="view-editor">
    <h3>Alle Standardansichten zurücksetzen</h3>
    <p>Für die ausgewählte Wärmepumpe werden Sichtbarkeit, Reihenfolge und Breiten der Widgets in allen Standardansichten auf die Vorgaben zurückgesetzt. Eigene Ansichten und importierte Kurvenansichten bleiben erhalten.</p>
    <?php form('save_view', ['view_series'=>$selected,'mode'=>'reset_defaults']); ?>
    <label><input type="checkbox" name="confirm" value="yes" required> Zurücksetzen bestätigen</label>
    <?php submit('Alle Standardansichten zurücksetzen'); ?>
</section>
