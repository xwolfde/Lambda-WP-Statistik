<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($canManageViews) || !empty($user['system_admin'])) {
    exit;
}
?>
<h2>Eigenes Konto löschen</h2>
<p>Die Löschung entfernt dein Profil, deine Anmeldedaten, Ersatzcodes, Sitzungen und persönlichen Ansichten dauerhaft. Sicherheitsereignisse unterliegen der Frist in der Datenschutzerklärung. Bereits heruntergeladene Kopien bleiben erhalten.</p>
<p>Sichere benötigte Daten vorab. Prüfe deine <a href="./?page=installations">Anlagen</a> vor der endgültigen Bestätigung. Geteilte Datenbereiche müssen vorab mit dem Plattform-Admin geklärt werden.</p>
<?php
$approval = $_SESSION['deletion'] ?? null;
if (AccountDeletion::valid($approval, $user)) {
    $hasPlants = false;
    echo '<h3>Schritt 2 von 2 · Endgültig bestätigen</h3><p>Diese Datenbereiche werden mit deinem Konto gelöscht.</p><ul>';
    foreach ($approval['scope'] as $area) {
        echo '<li><strong>' . escapeAccount($area['name']) . '</strong> · Anlagen ' . count($area['plants'])
            . ' · Archivdateien ' . $area['logs'] . ' · Gastzugänge ' . $area['guests'];
        if ($area['plants']) {
            $hasPlants = true;
            echo '<ul>';
            foreach ($area['plants'] as $name) {
                echo '<li>' . escapeAccount($name) . '</li>';
            }
            echo '</ul>';
        }
        echo '</li>';
    }
    echo '</ul>';
    form('delete_account', ['nonce'=>$approval['nonce']]);
    field('confirm_name', 'Gib deinen Benutzernamen „' . $user['username'] . '“ ein');
    echo '<label><input type="checkbox" name="confirm" value="yes" required> Ich möchte mein Konto und die aufgeführten Bereiche unwiderruflich löschen.</label>';
    if ($hasPlants) {
        echo '<label><input type="checkbox" name="confirm_plants" value="yes" required> Ich bestätige zusätzlich die Löschung aller aufgeführten Anlagen mit Messdaten, Archivdateien, Grafiken, Einstellungen und Gastzugängen.</label>';
    }
    submit('Mein Konto endgültig löschen');
    form('cancel_deletion');
    submit('Abbrechen');
} else {
    unset($_SESSION['deletion']);
    echo '<h3>Schritt 1 von 2 · Erneut anmelden</h3>'
        . '<p>Auch im vertrauten Netzwerk ist ein frischer Code erforderlich. Die Bestätigung ist fünf Minuten lang möglich.</p>';
    form('prepare_deletion');
    echo '<label>Aktuelles Passwort<input type="password" name="current" autocomplete="current-password" required></label>'
        . '<label>Frischer TOTP-Code oder Ersatzcode<input name="code" autocomplete="one-time-code" required></label>';
    submit('Anmelden und Löschung prüfen');
}
