[![Version](https://img.shields.io/badge/Version-1.0.1-blue)](package.json) [![Letzter Commit](https://img.shields.io/github/last-commit/xwolfde/Lambda-WP-Statistik?label=Letzter+Commit)](https://github.com/xwolfde/Lambda-WP-Statistik/commits/) [![GitHub License](https://img.shields.io/github/license/xwolfde/Lambda-WP-Statistik)](LICENSE) [![GitHub issues](https://img.shields.io/github/issues/xwolfde/Lambda-WP-Statistik)](https://github.com/xwolfde/Lambda-WP-Statistik/issues)

<!-- Generiert aus package.json und scripts/README.template.md -->

# xwolf Lambda Statistik

Eigenständige serverbasierte Analyse- und Visualisierungsanwendung für Lambda-Wärmepumpen. Keine Anlagensteuerung.

## Status
Nach der Anmeldung öffnet sich das Dashboard. Nach dem ersten Trendlog-Import zeigt es Energie, Arbeitszahl, Verdichterlaufzeit, Datenqualität und den Temperaturverlauf. Bei einer sichtbaren Wärmepumpe erscheinen die Statistiken direkt. Bei mehreren Geräten kannst du die Wärmepumpe auswählen. Kompakte Kennzahlen, Stromdiagramme und Stromkostenkarten folgen dem Dashboardzeitraum. Beim Temperaturverlauf, der Heatmap und weiteren Detailauswertungen kannst du über das Kalendersymbol einen eigenen Zeitraum wählen. Statuskarten zeigen die letzte Logmessung. Zeitangaben, Kalenderjahre und eigene Datumsbereiche verwenden die Zeitzone aus deinem Profil. Für den Import und die Erkennung von Heiztagen gilt die Zeitzone der Anlage. Die Detailtabelle enthält die Werte der einzelnen Zeitabschnitte. Unter „Konto“ findest du die Untertabs „Profil und Zeitzone“, „Passwort“, „TOTP und Ersatzcodes“, „Sitzungen“ und für Anlagenbesitzer „Gastzugänge“. Der Plattform-Admin verwaltet unter „Einstellungen“ die Bereiche Allgemein, Ansichten verwalten, Website, Mandanten und Systemverwaltung. Unter „Anlagen → Datenimport“ lassen sich Trendlogs hochladen. Vor dem ersten Start die [Anleitung zu Schlüsseln, Installation und Wiederherstellung](docs/SECURITY.md) beachten.

## Systemanforderungen

- PHP ab 8.5.0
- MySQL ab 8.4.0

## Autor

[xwolf](https://github.com/xwolfde) · <xwolf@xwolf.de>


## Lizenz

[GPL-3.0-only](LICENSE) – GNU General Public License, Version 3. [Drittanbieter](docs/BETRIEB.md#drittanbieter) und [Datenschutz](docs/DATENSCHUTZ.md).

## Entwicklung

Im Projektverzeichnis mit PHP ab 8.5, Composer, Node.js und npm starten.

```sh
composer install
npm ci
npm run assets:dev
php tests/bootstrap.php
php tests/config.php
php -S 127.0.0.1:8080 scripts/router.php
```

[Startseite öffnen](http://127.0.0.1:8080/). Den lokalen Server mit Strg+C beenden. Den Router immer angeben, damit der Server keine internen Projektdateien ausliefert. Ohne konfigurierten Datenbankbenutzer läuft nur der Systemcheck.

Die Quellen liegen in `src/js/` und `src/sass/`. Generierte Dateien unter `build/js/` und `build/css/` nur über die Build-Skripte ändern. [Installation und Upload](docs/BETRIEB.md) beachten.

| Befehl | Wirkung |
|---|---|
| `npm run assets:dev` | Entwicklungsassets ohne Versionsänderung erstellen |
| `npm run readme` | README aus `package.json` und `scripts/README.template.md` erstellen |
| `npm run check:delivery` | Nach dem Entwicklungsbuild Quellen, Lizenzhinweise und PNG-Metadaten lokal prüfen. [Uploadliste](docs/BETRIEB.md#manueller-upload) |
| `npm run version:sync` | Lockdatei und README mit der Paketversion abgleichen |
| `npm run watch` | Assets im Entwicklungsmodus fortlaufend erstellen |
| `npm run build` | Assets für den Produktivbetrieb ohne Versionsänderung erstellen |
| `npm run dev` | Entwicklungsassets erstellen und Vorabnummer erhöhen |
| `npm run prod` | Produktivassets erstellen und Patchversion erhöhen |
| `npm run release` | Produktivassets erstellen und Minorversion erhöhen |

`version:dev`, `version:prod` und `version:release` ändern die Version ohne Asset-Build. Ausgehend von 1.0.0 ergeben sie jeweils 1.0.0-1, 1.0.1 oder 1.1.0. Die Skripte veröffentlichen nichts.

## Datenbank konfigurieren

Lokal liest die Anwendung beim Start die Datei `.env` im Projektordner. Beispiel für eine Entwicklungsdatenbank mit Platzhaltern:

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_TIMEZONE=Europe/Berlin
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lambda_local
DB_USERNAME=
DB_PASSWORD=
```

Benutzer und Passwort lokal ergänzen. Pro Zeile einen Wert angeben. Anführungszeichen schützen Leerzeichen und Kommentarzeichen. Werte werden ohne Variablenersetzung gelesen. Umgebungsvariablen haben Vorrang. Auf dem Server die Variablen direkt setzen oder über `LAMBDA_ENV_FILE` eine lesbare Datei außerhalb des Webroots angeben. Keine lokale .env hochladen.

Bei gesetztem `DB_USERNAME` benötigt die Anwendung `pdo_mysql` und eine vorhandene Datenbank. Beim Verbindungsaufbau prüft sie die MySQL-Serverversion aus den [Systemanforderungen](package.json). [Details zur Verbindung](docs/BETRIEB.md).

## Erstinstallation

### 1. Anwendung vorbereiten

Eine eigene leere MySQL-Datenbank anlegen und die [Datenbankverbindung konfigurieren](#datenbank-konfigurieren). Das Datenbankkonto benötigt für die Einrichtung zusätzlich die Rechte `CREATE` und `CREATE VIEW`. Im Projektverzeichnis die PHP-Abhängigkeiten mit `composer install --no-dev` installieren. Die [generierten CSS- und JavaScript-Dateien](#entwicklung) unter `build/` müssen ebenfalls vorhanden sein.

### 2. Schlüssel erzeugen und hinterlegen

Einmal pro Installation im Projektverzeichnis in einer privaten Konsole oder per SSH ausführen:

```sh
php scripts/auth.php keys
```

Das Skript gibt zwei zufällig erzeugte Schlüssel als vollständige Konfigurationszeilen aus. Es schreibt sie nicht selbst in eine Datei. Beide Zeilen unverändert in die für diese Installation verwendete `.env` übernehmen oder als Umgebungsvariablen setzen.

| Schlüssel | Verwendung |
|---|---|
| `AUTH_KEY` | Verschlüsselt die TOTP-Geheimnisse. Dauerhaft aufbewahren, getrennt von der Datenbank sichern und bei Updates beibehalten. |
| `INSTALL_TOKEN` | Schützt die Ersteinrichtung. Den Wert rechts vom Gleichheitszeichen im Browser eingeben. |

Die Ausgabe vertraulich behandeln. Für lokale Entwicklung und Produktivbetrieb jeweils eigene Schlüssel erzeugen.

### 3. Einrichtung im Browser abschließen

1. Die Anwendung über HTTPS öffnen. Lokal ist auch [HTTP auf dem eigenen Rechner](http://127.0.0.1:8080/) möglich.
2. Den Installationsschlüssel und den Benutzernamen für das erste Konto eingeben.
3. Den QR-Code mit einer Authenticator-App scannen oder den angezeigten TOTP-Schlüssel manuell in der App eintragen.
4. Innerhalb von zehn Minuten den Installationsschlüssel erneut eingeben. Den ersten Mandanten, die E-Mail-Adresse und ein Passwort mit 12 bis 128 Zeichen angeben. Mit dem aktuellen sechsstelligen Code aus der App bestätigen.
5. Die zehn einmalig angezeigten Ersatzcodes getrennt vom Passwort sicher aufbewahren.

Die Anwendung legt zuerst die Tabellen für die Kontoverwaltung an. Sobald das erste Administratorkonto mit TOTP gespeichert ist, erstellt sie die Tabellen für Wärmepumpendaten und die Ansicht `hourly_kpis`. Bei jedem Aufruf der angemeldeten Startseite als Systemadmin ergänzt sie fehlende Objekte. Dafür bleiben die entsprechenden Erstellungsrechte erforderlich. Vorhandene Tabellen bleiben unverändert. Verlorene Daten können nur aus einer Sicherung wiederhergestellt werden.

Das erste Konto erhält Systemrechte und die Adminrolle im ersten Mandanten. Danach ist die Ersteinrichtung gesperrt. `INSTALL_TOKEN` aus der Konfiguration entfernen und **`AUTH_KEY` beibehalten**. Weitere Hinweise zur [Anmeldung und Wiederherstellung](docs/SECURITY.md).

### 4. Öffentliche Seiten prüfen

Impressum, Datenschutz und Barrierefreiheit sind über den Footer ohne Anmeldung erreichbar. Bei der Einrichtung werden Name und E-Mail-Adresse des ersten Systemadmins einmalig ins Impressum übernommen. Ohne Namen bleibt ein Platzhalter. Bei bestehenden Installationen ergänzt der nächste Aufruf als Systemadmin fehlende Seiten anhand des ältesten aktiven Systemadmin-Kontos.

Unter **Einstellungen → Website** den Seitentitel und das Logo festlegen und die Vorlagen vor dem öffentlichen Betrieb anpassen. Insbesondere Anschrift, Hosting, Datenverarbeitung und tatsächlichen Stand der Barrierefreiheit prüfen. Die Texte sind Ausgangspunkte und keine rechtliche Prüfung. Änderungen am Profil aktualisieren das Impressum nicht. Gespeicherte Seitentexte erscheinen sofort öffentlich. HTML wird als Text angezeigt.

### 5. Titel und Logo anpassen

Der Plattform-Admin kann unter **Einstellungen → Website** den Seitentitel und das Logo für die gesamte Installation ändern. Ein leeres Titelfeld verwendet den Standardtitel aus `package.json`. Das App-Logo mit dem roten X und drei Statistikbalken dient auch als Browser-Symbol und wird lokal als `assets/logo.png` mitgeliefert. Diese Datei beim Upload mitnehmen.

Für eigene Logos wird PHP-GD benötigt. Zulässig sind PNG-Dateien bis 512 KiB und 1024 × 1024 Pixel. Das eigene Logo wird in MySQL gespeichert. „Xwolf-Standardlogo wiederherstellen“ entfernt das eigene Logo. Bei bestehenden Installationen ergänzt der nächste Aufruf als Systemadmin die Einstellungstabelle.

## Anlagenbesitzer und Gastzugänge

Nach einem Update das Dashboard einmal als Plattform-Admin öffnen, damit die Anwendung die Tabelle für Gastzugänge ergänzt.

1. Unter **Einstellungen → Mandanten → Anlagenbesitzer anlegen** richtet der Plattform-Admin ein Konto mit eigenem Datenbereich ein. Der Besitzer aktiviert bei der ersten Anmeldung TOTP und verwaltet seine Wärmepumpen und Importe unter **Anlagen**.
2. Nach dem Import unter **Konto → Ansichten verwalten** die Wärmepumpe wählen, Widgets festlegen, einen Namen vergeben und **Als Kopie anlegen** wählen. Der Plattform-Admin findet denselben Editor unter **Einstellungen → Ansichten verwalten**.
3. Unter **Konto → Gastzugänge** die eigene Ansicht wählen, E-Mail und Passwort festlegen und den Zugang anlegen. Den Anmeldelink kopieren und das Passwort separat mitteilen. Für **Einladung per E-Mail senden** in der `.env` die öffentliche Basisadresse inklusive eventuellem Unterverzeichnis setzen, etwa `PUBLIC_URL=https://example.org/statistik`. Der Versand über PHP `mail()` erfolgt erst auf Knopfdruck.
4. Gäste melden sich über den Link mit E-Mail und Passwort ohne TOTP an. Sie können Zeiträume ändern und angebotene CSV-Dateien herunterladen. Änderungen an der freigegebenen Ansicht sehen alle zugehörigen Gäste. Ein Widerruf oder das Löschen der Ansicht beendet den Zugriff auch für laufende Sitzungen.

Unter **Heizbetrieb** vergleicht ein Tagesdiagramm die Heizarbeitszahl mit der Außentemperatur. Unter **Auswertung** zeigt [Auffälligkeiten im Messverlauf](docs/WIDGETS.md#auffälligkeiten-im-messverlauf) Reglerstörungen, auffällige Messwerte und Datenlücken im Dashboardzeitraum.

## Kennkarten

Im Dashboard zeigt **Kennkarten** die Arbeitszahlen für Heizen, Warmwasser und die gesamte Wärmepumpe sowie acht Kacheln zu Energie, Kosten, Temperatur und Betrieb. Drei weitere Arbeitszahlen vergleichen den Heizbetrieb unter 0 °C, von 0 bis unter 10 °C und ab 10 °C Außentemperatur. In den unveränderten Ansichten **Kennkarten** und **Heizbetrieb** erscheinen sie bei passenden Messdaten. Alle Messkarten folgen dem Dashboard-Zeitraum und können unter **Einstellungen → Ansichten verwalten** einzeln angeordnet, ein- und ausgeblendet werden. Darunter zeigt **Anlage** die aktuellen technischen Angaben zur ausgewählten Wärmepumpe. Die Skalen zeigen Auswertungen des gewählten Zeitraums. Unter **Einstellungen → Allgemein** kann der Plattform-Admin den Skalenendwert ändern (Standard 8). Nach dem Update einmal das Dashboard als Plattform-Admin öffnen.

## Mein Konto

Unter **Konto → Profil und Zeitzone** siehst du deinen festen Loginnamen und kannst deine E-Mail-Adresse sowie deinen optionalen Namen ändern. Ohne Namen erscheint der Loginname. Wähle die Zeitzone für die Anzeige von Datum und Uhrzeit aus der nach Regionen gegliederten Liste. Die Zeitzone des Anlagenstandorts wählst du unabhängig davon unter **Anlagen**. Änderungen am Profil überschreiben kein bestehendes Impressum.

**Hinweis zum Update** Beim nächsten Aufruf als Plattform-Admin entfernt die Anwendung die bisherigen Datenbankspalten für Vor- und Nachname endgültig. Der bisherige Anzeigename bleibt unverändert als Name erhalten. Für diese Änderung benötigt die Anwendung das ALTER-Recht auf der Tabelle `users`.

## Eigenes Konto löschen

Unter **Konto → Konto löschen** melden sich Anlagenbesitzer mit ihrem aktuellen Passwort und einem frischen TOTP- oder Ersatzcode erneut an. Dies gilt auch in vertrauten Netzen. Die Freigabe ist fünf Minuten gültig. Prüfe die aufgeführten Bereiche, gib deinen Benutzernamen ein und bestätige die Kontolöschung. Vorhandene Anlagen mit Messdaten, Archiv, Grafiken und Gastzugängen musst du zusätzlich bestätigen. Erst **Mein Konto endgültig löschen** entfernt die Daten. Bis dahin kannst du abbrechen.

Sichere benötigte Daten vorher. Der Anlagenexport enthält keine Messdaten. Bei geteilten oder früheren Zuordnungen muss der Plattform-Admin die Bereiche prüfen. Das Plattform-Admin-Konto ist ausgeschlossen. Sicherheitsereignisse, externe Sicherungen und bereits heruntergeladene Kopien haben eigene Aufbewahrungsfristen.

## Anlagen übertragen

Unter **Anlagen → Meine Anlagen** das **Exportformat** wählen (CSV ist voreingestellt, JSON ist optional). **Anlagendaten exportieren** lädt die zuletzt gespeicherten Angaben einer Anlage herunter. Die Datei enthält auch Modulbezeichnungen, elektrische Leistungen und alle Stromtarife mit Gültigkeitsdatum und Nachtzeiten. Bewahre sie vertraulich auf. Eigene Grafik, Messdaten, Trendlogs, Änderungsprotokoll, Ansichten und Konten bleiben vor Ort.

Unter **Anlagen → Neue Anlage → Anlagendaten importieren** den CSV- oder JSON-Export (bis 256 KiB) auswählen und **Als neue Anlage importieren** drücken. Jeder Import erstellt eine eigenständige Anlage im gewählten Bereich. Anschließend lassen sich Messdaten separat über **Datenimport** hinzufügen.

Die Anwendung erkennt das Format am Inhalt. CSV verwendet UTF-8, Semikolon und die Spalten **Feld** und **Wert**. Die ersten beiden Datenzeilen enthalten Format und Version. Beim Bearbeiten in Tabellenprogrammen beide Spalten als Text importieren, damit Preise, Datumsangaben und Uhrzeiten erhalten bleiben. Das Schutzzeichen vor möglichen Formeln entfernt die Anwendung beim Einlesen.

## Anlagen erfassen

Unter **Anlagen → Meine Anlagen** erscheint das Schemabild direkt über den technischen Angaben jeder Wärmepumpe. Nach Änderungen aktualisiert sie sich beim Speichern. Heizkreise werden mit ihrer Anzahl dargestellt, bestätigte Speicher mit dem bekannten Volumen. Unbekannte und ausgeschlossene Komponenten stehen separat. Die Linien zeigen die Zugehörigkeit zur Anlage. Die Rohrführung lässt sich aus den erfassten Angaben nicht ableiten.

Unter **Schemabild ändern** können Anlagenbesitzer eine eigene Grafik hochladen oder ersetzen (PNG oder JPEG, maximal 2 MiB und 2560 × 2560 Pixel, PHP-GD erforderlich). Sie bleibt auch nach Änderungen der Anlagendaten sichtbar. Ein Klick öffnet die Originalgröße. Beim Entfernen erscheint wieder die automatisch erzeugte Übersicht. Nach einem Update das Dashboard einmal als Plattform-Admin öffnen, um die Bildtabelle anzulegen.

Nach der Anmeldung unter **Anlagen → Neue Anlage** das Formular des passenden Mandanten ausfüllen. Unter **Meine Anlagen** öffnet der Link **Datenimport** den Upload mit vorausgewählter Wärmepumpe. Frühere Stände findest du unter **Änderungshistorie**. Anlagenname, Zeitzone und Bezeichnung der Wärmepumpe sind erforderlich. Modell, Firmware, Hydraulikschema, Heizkreise, Speicher und elektrische Messgrenze lassen sich später ergänzen. Für jede weitere Wärmepumpe legst du eine eigene Anlage an. Anlagenbesitzer können unter **Anlagen → Meine Anlagen → Anlage löschen** eine Anlage einschließlich ihrer Messdaten und Importdateien [endgültig entfernen](docs/SECURITY.md#anlagen-löschen).

Die Info-Schaltflächen erklären die Angaben und ihre Quellen. Zähle getrennt geregelte Heizkreise. Für Warmwasser- und Pufferspeicher jeweils Ja, Nein oder Unbekannt wählen. Bei Ja lässt sich das Nennvolumen in Litern ergänzen. Modulnamen aus den Logheadern bleiben getrennt erhalten.

„Was erfasst die Strommessung?“ beschreibt die Verbraucher, deren Strom in der WP-Aufnahme enthalten ist. Hinweise dazu geben das Messkonzept oder der Stromlaufplan. Bei Unklarheit das Feld leer lassen. Die Angabe dient der Dokumentation.

Aktive Mitglieder sehen die eigenen Anlagen. Für Änderungen wird die Adminrolle im jeweiligen Mandanten benötigt. Bei bestehenden Installationen ergänzt der nächste Aufruf als Systemadmin die Historientabelle. Es werden keine Einstellungen an der Wärmepumpe verändert.

## Trendlogs importieren

Unter **Anlagen → Datenimport** als Bearbeiter oder Anlagenbesitzer die passende Wärmepumpe wählen. Eine tägliche `.log` oder ein ZIP mit Tageslogs derselben Wärmepumpe hochladen. Im ZIP sind ausschließlich Ordner, Lambda-Tageslogs und die optionale `oszisettings.csv` erlaubt. Die optionale Kurvendatei (bis 64 KiB) wird mit den Logspalten abgeglichen. Anlagenbesitzer können sie auch unter **Anlagen → Angaben bearbeiten** einzeln hochladen. Im Datenimport erscheint eine Vorschau. Anlagenbesitzer können ausgewählte Temperaturkurven als neue persönliche Ansicht speichern. Die Anwendung prüft alle Einträge vor dem Import. Anlagenbesitzer können Vorschläge aus den Kopfzeilen einzeln prüfen und übernehmen. Die [Kurvenauswahl](docs/OSZISETTINGS.md) bleibt separat.

Nach dem Upload berechnet die Anwendung [Stundenwerte und Betriebsereignisse](docs/KENNZAHLEN.md) aus den archivierten Messungen der Wärmepumpe. Auch ein erneuter Upload eines vorhandenen Logs stößt die Neuberechnung an. Im Importbericht stehen die Anzahl der UTC-Stunden und Ereignisse der gesamten Messreihe.

Identische Dateien werden beim Wiederimport erkannt. Für ältere Importe mit ausgeschlossener Herbststunde dasselbe Tageslog oder ZIP erneut hochladen. Bei ausreichenden Hinweisen ergänzt die Anwendung die zweite Stunde einmalig und weist die Zuordnung als abgeleitet aus. Die fehlende erste Stunde wird nicht aufgefüllt.

Für ZIP wird die PHP-Erweiterung `zip` benötigt, für das Archiv `zlib`. In der Umgebung oder `.env` mit `IMPORT_ARCHIVE_DIR` einen absoluten, für PHP beschreibbaren Pfad außerhalb aller Webroots festlegen. Standard ist ein Nachbarordner des Projektordners mit dem Namen `.xls-archive-<Projektordner>`. Archiv und Datenbank zusammen sichern. [Importregeln](docs/DATABASE.md) beachten.

## Dokumentation
- [Feldkatalog](docs/FIELD-CATALOG.md)
- [Installation und Betrieb](docs/BETRIEB.md)
- [Datenzugriff und Aufbewahrung](docs/DATENSCHUTZ.md)
- [Datenbank](docs/DATABASE.md)
- [Tabellenschema für MySQL](docs/schema.sql)
- [Kennzahlen und Berechnung](docs/KENNZAHLEN.md)
- [Sicherheit](docs/SECURITY.md)
- [Dashboard und Widgets](docs/WIDGETS.md)
- [Kurvenauswahl](docs/OSZISETTINGS.md)
