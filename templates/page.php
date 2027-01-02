<?php

declare(strict_types=1);

use Xwolf\Lambda\SitePages;

if (!isset(SitePages::TITLES[$slug])) {
    exit;
}
$content = $pages[$slug]['content'] ?? SitePages::defaults()[$slug];
?>
<h1><?= SitePages::TITLES[$slug] ?></h1>
<?php foreach (preg_split('/\n{2,}/', $content) as $paragraph) { ?>
    <p><?= \Xwolf\Lambda\HttpGuard::html($paragraph) ?></p>
<?php } ?>
<?php if ($slug === 'datenschutz') { ?>
    <section aria-labelledby="data-retention">
        <h2 id="data-retention">Konten, Anlagendaten und Löschung</h2>
        <p>Für die Anmeldung und die Zuordnung von Anlagen speichert die Anwendung Loginname, E-Mail-Adresse, optional einen Namen sowie die Zeitzone und Zugriffsrechte. Passwörter werden als Hashwerte gespeichert. Die QR-Codes für die Zwei-Faktor-Anmeldung entstehen im Browser. Das Sperren eines Kontos oder das Löschen eines Mandanten lässt das Benutzerkonto bestehen. Anlagenbesitzer können ihr Konto unter „Konto → Konto löschen“ nach erneuter Anmeldung und ausdrücklicher Bestätigung selbst löschen. Bestehende Anlagen einschließlich Archiv erfordern eine zusätzliche Bestätigung. Bei geteilten Bereichen ist eine Klärung mit dem Plattform-Admin erforderlich. Alle Sitzungen und Gastfreigaben enden bei der Kontolöschung. Sicherheitsereignisse bleiben bis zur regulären Bereinigung erhalten.</p>
        <p>Zur Auswertung speichert die Anwendung Anlagenangaben mit früheren Ständen, Stromtarife, eigene Schemabilder, Trendlogs, berechnete Werte und Ansichten. Verbrauchsverläufe können Rückschlüsse auf die Anwesenheit zulassen. Für diese Daten gibt es keine automatische Altersgrenze. Beim Löschen einer Anlage werden ihre Messdaten und das eigene Schemabild entfernt. Die zugehörigen Archivdateien werden anschließend zur Löschung verarbeitet. Eine technische Löschreferenz bleibt bis zur Löschung des Mandanten erhalten.</p>
        <h3>Gastzugänge und Downloads</h3>
        <p>Bei einer Freigabe werden E-Mail-Adresse, Passwort-Hash und die Zuordnung zur Ansicht und Wärmepumpe gespeichert. Auf Wunsch des Besitzers wird der persönliche Anmeldelink per E-Mail verschickt. Gäste dürfen die freigegebenen Daten ansehen und angebotene CSV-Dateien herunterladen. Der Widerruf entfernt den Gastzugang. Bereits zugestellte E-Mails und heruntergeladene Kopien bleiben beim Empfänger.</p>
        <h3>Anmeldeschutz und Speicherfristen</h3>
        <p>Zum Schutz der Anmeldung verarbeitet die Anwendung Hashwerte der IP-Adresse und des Anmeldenamens. Zehn Fehlversuche innerhalb einer Stunde sperren die IP-Adresse für eine Stunde. Eine erfolgreiche Anmeldung setzt den IP-Zähler zurück. Ältere IP-Fehlversuche werden bei weiteren Anmeldevorgängen schrittweise entfernt.</p>
        <p>Für Sicherheitsereignisse wie Anmeldungen und Kontenänderungen beträgt die eingestellte Aufbewahrungsfrist <strong><?= $config->auditDays ?> <?= $config->auditDays === 1 ? 'Tag' : 'Tage' ?></strong>. Die Bereinigung erfolgt bei erfolgreicher regulärer Anmeldung. Dabei entfernt die Anwendung auch ältere Anmeldezähler, abgelaufene Anmeldeschlüssel und abgelaufene Sitzungen ohne gültigen Anmeldeschlüssel. Ohne weitere Anmeldung können Einträge länger gespeichert bleiben.</p>
    </section>
    <section aria-labelledby="browser-storage">
        <h2 id="browser-storage">Cookies und lokaler Browserspeicher</h2>
        <h3>Cookies für die Anmeldung</h3>
        <p>Der Browser sendet diese Cookies bei Anfragen an diese Website mit. Die Anwendung setzt sie für den Pfad <code>/</code> mit <code>HttpOnly</code> und <code>SameSite=Lax</code>, bei HTTPS zusätzlich mit <code>Secure</code>.</p>
        <ul>
            <li><code>lambda_sid</code> enthält eine zufällige Sitzungskennung. Sie ordnet Anfragen und Formulare deiner Sitzung zu, auch vor der Anmeldung. Das Cookie gilt üblicherweise für die Browsersitzung. Der Server beendet eine Anmeldung nach 60 Minuten ohne Aktivität oder spätestens nach zwölf Stunden.</li>
            <li><code>lambda_keep</code> wird nur bei „Auf diesem Gerät 30 Tage angemeldet bleiben“ gesetzt. Es enthält einen zufälligen Anmeldeschlüssel aus 64 Hexadezimalzeichen. Damit kann die Anwendung eine neue Sitzung starten. Dabei ersetzt sie den Schlüssel. Die ursprüngliche Frist von höchstens 30 Tagen bleibt bestehen. Beim Abmelden löscht die Anwendung dieses Cookie.</li>
        </ul>
        <h3>Farbmodus im Local Storage</h3>
        <p>Der Browser speichert den gewählten Farbmodus unter <code>lambda-theme</code> als <code>dark</code> (dunkel) oder <code>light</code> (hell). Die Einstellung bleibt nach der Abmeldung ohne festes Ablaufdatum erhalten. Sie wird beim Seitenaufruf lokal gelesen. Du kannst sie über die Website-Daten deines Browsers löschen.</p>
    </section>
<?php } ?>
<?php if (!empty($signedIn) && !empty($user['system_admin'])) { ?>
    <a href="./?page=settings&amp;tab=pages#edit-<?= $slug ?>">Seite bearbeiten</a>
<?php } elseif (empty($signedIn)) { ?>
    <a href="./">Zur Startseite</a>
<?php } ?>
