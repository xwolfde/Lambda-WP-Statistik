<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($canManageViews)) {
    exit;
}
echo '<h2>Gastzugänge</h2>';
if (isset($_SESSION['guest_notice'])) {
    echo '<p role="status">' . escapeAccount($_SESSION['guest_notice']) . '</p>';
    unset($_SESSION['guest_notice']);
}
$choices = $guests->choices($id);
echo '<p>Gäste sehen eine eigene Ansicht einer Wärmepumpe, dürfen Zeiträume ändern und angebotene CSV-Dateien herunterladen. Änderungen an der freigegebenen Ansicht werden für Gäste sichtbar.</p>';
if ($choices) {
    form('add_guest');
    echo '<label>Anlage und Ansicht<select name="choice" required><option value="">Bitte auswählen</option>';
    foreach ($choices as $choice => $label) {
        echo '<option value="' . escapeAccount($choice) . '">' . escapeAccount($label) . '</option>';
    }
    echo '</select></label>';
    credentials();
    submit('Gastzugang anlegen');
} else {
    $location = $user['system_admin'] ? 'settings' : 'account';
    echo '<p>Speichere zuerst unter <a href="./?page=' . $location . '&amp;tab=views">Ansichten verwalten</a> eine eigene Kopie mit den gewünschten Widgets.</p>';
}
foreach ($guests->owned($id) as $key => $item) {
    echo '<details><summary>' . escapeAccount(implode(' · ', [$item['email'], $item['name'], $item['title']])) . '</summary>';
    echo '<p><a href="./?guest=' . $key . '">Anmeldelink</a> für den Gast kopieren und das Passwort separat mitteilen. Die Anmeldung erfolgt ohne TOTP.</p>';
    if (GuestAccess::validUrl($config->publicUrl)) {
        form('invite_guest', ['invitation'=>$key]);
        submit('Einladung per E-Mail senden');
    } else {
        echo '<p>Für den E-Mail-Versand muss der Plattform-Admin PUBLIC_URL als HTTPS-Adresse konfigurieren.</p>';
    }
    form('remove_guest', ['invitation'=>$key]);
    echo '<label><input type="checkbox" name="confirm" value="yes" required> Zugang einschließlich aktiver Sitzungen widerrufen</label>';
    submit('Gastzugang entfernen');
    echo '</details>';
}
