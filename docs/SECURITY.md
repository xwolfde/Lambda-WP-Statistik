# Sicherheit

## Anfragen und Formulare

Die Anwendung akzeptiert GET, HEAD und POST. Formulare senden POST als URL-kodierte Felder oder Multipart-Daten mit einem sitzungsgebundenen CSRF-Token. Browseranfragen mit der Herkunftsangabe `cross-site` oder `same-site` werden bei POST abgewiesen. Formulare deshalb auf derselben Kombination aus Protokoll, Host und Port öffnen und absenden. Fehlt die Herkunftsangabe, bleibt die Tokenprüfung aktiv.

Formularfelder erwarten UTF-8-Text ohne Nullbytes. Bei URL-Parametern dürfen nur `range` und `curves` flache Listen oder Zuordnungen enthalten. Eine ungültige Feldstruktur ergibt HTTP 400, eine unzulässige Methode HTTP 405 und ein nicht unterstützter Formulartyp HTTP 415. Bei einem veralteten Formular die Seite neu laden und die Angaben erneut prüfen.

Jeder Upload ist an seine Formularaktion gebunden. Die Anwendung prüft den PHP-Uploadstatus, die Herkunft der temporären Datei und die tatsächliche Dateigröße vor den formatspezifischen Prüfungen. Die Berechtigungen für Anlagen und Datenbereiche werden separat geprüft.

## Anmeldung und Einrichtung

1. PHP 8.5 mit den Erweiterungen aus Config, Argon2id und MySQL ab 8.4 bereitstellen. Im Projektverzeichnis `composer install --no-dev` und für die Entwicklung `npm ci` sowie `npm run assets:dev` ausführen. Für die Übertragung die [Uploadliste](BETRIEB.md#manueller-upload) verwenden.
2. Eigene leere Datenbank verwenden. Zur Einrichtung werden auch CREATE, CREATE VIEW und beim alten leeren Entwurf ALTER benötigt. Bestehende Daten vor Änderungen sichern. Das Installationsformular erweitert den leeren Vorläufer mit den beiden upgrade-Skripten. Befüllte Altbestände nicht automatisch migrieren. DDL ist nicht transaktional. Bei abgebrochener Schemaerstellung Tabellenbestand prüfen.
3. `php scripts/auth.php keys` einmal je Installation in einer privaten Konsole ausführen und die beiden ausgegebenen Zeilen in die geschützte Umgebung übernehmen. AUTH_KEY ist ein zufälliger Base64-kodierter 32-Byte-Schlüssel. Getrennt von der Datenbank sichern und bei Updates beibehalten. INSTALL_TOKEN ist der einmalige Installationsschlüssel. Keine Ausgaben weitergeben oder protokollieren. Bevorzugt LAMBDA_ENV_FILE außerhalb des Webroots verwenden. Die Projekt-.htaccess verbietet .env und Varianten zusätzlich per mod_rewrite. Auf dem Zielsystem mit aktivierter .htaccess prüfen.
4. Über HTTPS öffnen (lokal auch HTTP auf Loopback). Installationsschlüssel und Benutzername eingeben. QR-Code lokal scannen oder den Schlüssel manuell übernehmen. Innerhalb von zehn Minuten Schlüssel erneut eingeben, Mandant, E-Mail, Passwort und aktuellen TOTP-Code bestätigen. Das erste Konto erhält Systemrechte und die Adminrolle dieses Mandanten. Die zehn Ersatzcodes werden einmal angezeigt. Getrennt aufbewahren. Sobald ein Konto existiert, ist die Installation gesperrt. INSTALL_TOKEN anschließend entfernen.

### Konten und Berechtigungen

- Benutzername eindeutig, E-Mail verpflichtend, Name optional. Deutsch, Europe/Berlin. Kein Profilbild, kein öffentlicher Registrierungsweg. Passwort mit 12 bis 128 Zeichen, Argon2id, keine erzwungene Rotation oder Sonderzeichenpflicht.
- Der Plattform-Admin verwaltet Konten, Datenbereiche und globale Einstellungen. Bei mehreren bisherigen Systemadmins ist das aktive Systemkonto mit der kleinsten ID maßgeblich. Eine Änderung der Aktivierung kann diese Auswahl ändern. Für den Zugriff auf Messdaten ist eine aktive Zuordnung zum Bereich erforderlich.
- Anlagenbesitzer erhalten bei der Einrichtung einen eigenen Bereich. Sie verwalten dort Anlagen, Messdaten, persönliche Ansichten und Gäste. Bestehende Lese- und Bearbeitungsrechte bleiben erhalten und können entzogen werden. Neue Konten erhalten keine dieser alten Zwischenrollen.
- Gäste benötigen den persönlichen Link, ihre E-Mail-Adresse und ein Passwort. Sie verwenden kein TOTP. Einladungen enthalten kein Passwort. Gastzugänge gelten für genau eine persönliche Ansicht und Messreihe. Bei jeder Anfrage werden Freigabe und Rechte des Besitzers geprüft. Gäste dürfen Zeiträume wechseln und die CSV-Exporte sichtbarer Widgets nutzen.
- Die Gastsitzung endet nach einer Stunde Inaktivität oder spätestens nach zwölf Stunden. Nach Widerruf oder Löschung der Ansicht wird die nächste Anfrage abgewiesen. Bereits heruntergeladene Daten bleiben beim Empfänger.
- Passwort-Reset administrativ, ohne E-Mail-Versand. Neues Passwort vertraulich übergeben und nach Anmeldung ändern. Bei Geräteverlust kann die Administration auch TOTP zurücksetzen. Für das letzte Systemkonto per SSH mit derselben Konfiguration `php scripts/auth.php recover BENUTZERNAME` ausführen. Das aktiviert das Konto, ersetzt das Passwort durch ein zufälliges, beendet Sitzungen und entfernt den bisherigen Faktor und die Ersatzcodes. Das neue Passwort wird einmal im Terminal ausgegeben.

### Anmeldung und Sitzungen

TOTP über pragmarx/google2fa, sechs Stellen, 30 Sekunden, Toleranz ± ein Schritt. Ein akzeptierter Zeitschritt kann nicht nochmals verwendet werden. Geheimnisse sind mit Sodium Secretbox verschlüsselt. QR-Erzeugung lokal über qrcode-generator (MIT, Kazuhiko Arase). Ersatzcodes enthalten je 96 Zufallsbits und werden als SHA-256-Hash gespeichert. Faktorwechsel und neue Ersatzcodes erfordern Passwort und frischen Faktor oder Ersatzcode. Passwort- und Faktorwechsel widerrufen bestehende Sitzungen.

Variante B ist standardmäßig aus. Beispiel für eine explizite Freigabe: `AUTH_TRUSTED_NETWORKS=127.0.0.1/32,::1/128,192.168.1.0/24`. Nur REMOTE_ADDR zählt. Keine Forwarded-Header. Hinter einem Proxy weder Proxyadresse noch Proxy-Netz freigeben. Vorher die tatsächliche Client-IP und HTTPS-Erkennung am Server prüfen. Auch im freigegebenen Netz bleiben Passwort, erste TOTP-Einrichtung und Berechtigungsprüfungen Pflicht. Sitzungen ohne zweiten Faktor sind nur dort gültig.

Sitzungen laufen nach 60 Minuten Inaktivität oder spätestens zwölf Stunden ab. Optional erzeugt ein rotierender Cookie bis 30 Tage nach der Anmeldung neue Sitzungen. Einzelne oder alle Sitzungen sind im Profil widerrufbar. Cookies sind HttpOnly und SameSite=Lax, über HTTPS zusätzlich Secure. POST mit CSRF-Prüfung. Ab drei Fehlversuchen pro IP oder Benutzername steigt die Wartezeit von einer bis 64 Sekunden. Nach 15 Minuten ohne Fehlversuch beginnt die Zählung neu. Sicherheitsereignisse ohne Passwörter oder Codes werden bei erfolgreicher regulärer Anmeldung bereinigt (AUTH_AUDIT_DAYS, Standard 90 Tage). Ohne Anmeldung kann die tatsächliche Aufbewahrung länger sein.

## Mandanten löschen

Unter **Einstellungen → Mandanten** den Mandanten anhand von Name und ID auswählen, **Mandant löschen** öffnen, den Namen exakt eingeben und die endgültige Löschung bestätigen. Nur Systemadmins können dies ausführen. Auch der letzte Mandant kann gelöscht werden. Die globale Anmeldung bleibt eingerichtet.

Die Anwendung prüft die registrierten Archivdateien vorab. Fehler dabei verhindern die Löschung. Eine Datenbanktransaktion entfernt Mitgliedschaften, Anlagen, Historien, Importe, Messwerte, Ansichten, Freigaben und das mandanteninterne Protokoll. Benutzerkonten, andere Mandanten, externe Backups und das globale Sicherheitsprotokoll bleiben erhalten. Dieses enthält die Löschaktion mit Konto- und Mandanten-ID.

Erst nach erfolgreichem Datenbankabschluss werden die registrierten Dateien gelöscht. Bei einem Hinweis auf unvollständige Bereinigung das Verzeichnis der angegebenen Mandanten-ID unter IMPORT_ARCHIVE_DIR prüfen. Unbekannte Dateien werden nicht automatisch entfernt.

## Anlagen löschen

Unter **Anlagen → Meine Anlagen** bei der betreffenden Anlage **Anlage löschen** öffnen. Den Namen exakt eingeben, die endgültige Löschung bestätigen und **Anlage endgültig löschen** wählen. Nur aktive Admins des betroffenen Mandanten dürfen löschen. Bei einer zwischenzeitlichen Änderung der Anlagendaten muss die aktuelle Fassung erneut geprüft werden.

Die Löschung betrifft alle Geräte dieser Anlage einschließlich Historie, Tarifen, Messreihen, Importen, Aggregaten und Ereignissen. Sie entfernt auch die zugehörigen Widgets aller Konten, dadurch leere Ansichten und Freigaben betroffener Ansichten. Andere Anlagen, ihre Messwerte, Konten und externe Backups bleiben erhalten. Im Mandantenprotokoll bleiben Zeitpunkt, ausführendes Konto, Anlagen-ID und höchste zugehörige Geräte-ID. Diese IDs werden bei neuen Anlagen nicht erneut vergeben.

Für die registrierten Dateien gilt die Archivprüfung der Mandantenlöschung. Erst nach erfolgreichem Datenbankabschluss werden die betreffenden Dateien entfernt. Bei einem Warnhinweis das Mandantenarchiv prüfen. Das Verzeichnis wird mit anderen Anlagen geteilt und bleibt bestehen.

## Websiteweite IP-Sperre

Ab dem zehnten fehlgeschlagenen Anmeldeversuch derselben IP innerhalb der jeweils letzten 60 Minuten ist die Website für diese IP eine volle Stunde gesperrt. Abgewiesene Loginversuche während der kurzen Drosselung zählen mit. Das gilt über alle Benutzernamen hinweg, auch für vertrauenswürdige Netze. Eine vollständig erfolgreiche Anmeldung löscht den IP-Zähler. Ein richtiges Passwort vor der noch ausstehenden ersten TOTP-Aktivierung reicht dafür nicht aus. Aufrufe während der Sperre verlängern sie nicht.

Die Prüfung erfolgt vor der Sitzung und umfasst öffentliche Seiten, Logo, CSS und JavaScript. Gesperrte Anfragen erhalten [HTTP 429](https://www.rfc-editor.org/rfc/rfc6585#section-4) mit Retry-After in Sekunden. Die aktualisierte .htaccess muss mit ausgeliefert werden. Andere Server müssen auch öffentliche Dateien über den Einstiegspunkt leiten. Caches dürfen die Prüfung nicht umgehen.

Maßgeblich ist REMOTE_ADDR. Bei gemeinsamer IP sind alle Nutzer dieser Adresse betroffen, auch bereits angemeldete. Hinter einem Proxy vor Inbetriebnahme sicherstellen, dass der Webserver die richtige Client-IP bereitstellt. Die Anwendung wertet keine vom Browser gelieferten Weiterleitungsheader aus.

Die Anwendung ergänzt login_ip_failures bei bestehenden Installationen automatisch vor der Anmeldung. Sie speichert einen SHA-256-Hash der IP mit Präfix, UTC-Zeit und gegebenenfalls das Sperrende. Abgelaufene Einträge zählen sofort nicht mehr und werden bei weiteren Anmeldeversuchen in begrenzten Mengen entfernt. Ohne weitere Anmeldungen können sie länger gespeichert bleiben.

## Aufbewahrung

[Datenzugriff, Speicherfristen und Kontolöschung](DATENSCHUTZ.md)
