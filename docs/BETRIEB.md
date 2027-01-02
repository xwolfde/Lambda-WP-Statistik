# Installation und Betrieb

## Konfiguration und PDO

[Config](../includes/Config.php) verwendet zuerst die Systemvariablen, dann Werte aus der ausgewählten Datei und zuletzt interne Vorgaben. Die Datei wird einmal je Start eingelesen. LAMBDA_ENV_FILE ersetzt den Standardpfad. Fehlt die ausdrücklich angegebene Datei, bricht der Start ab. Die lokale Standarddatei ist optional. Bei mehrfacher Angabe gewinnt die letzte Zeile. Keine Shell-Auswertung oder mehrzeiligen Werte. APP_TIMEZONE setzt die PHP-Standardzeitzone. APP_ENV und APP_DEBUG stehen der Anwendung zur Verfügung, aktivieren aber keine öffentliche Fehlerausgabe.

[Database](../includes/Database.php) baut pro Instanz eine wiederverwendbare PDO-Verbindung auf. Der Systemcheck überspringt die Verbindung bei leeren Zugangsdaten. Die Datenbankklasse selbst liefert nur geprüfte Verbindungen. PDO verwendet utf8mb4, native vorbereitete Anweisungen, deaktivierte Mehrfachanweisungen, Fehlermeldungen als Exceptions und assoziative Ergebniszeilen. Die Serverversion kommt aus PDO::ATTR_SERVER_VERSION. MariaDB wird abgewiesen. SQL-Sitzungen verwenden UTC.

Bei Verbindungsfehlern wird der Start mit HTTP 503 bzw. CLI-Exitcode 1 abgebrochen. Die Ausgabe enthält keine Treiberdiagnose. Es werden keine Tabellen angelegt und keine Daten migriert. Der erfolgreiche Systemcheck bestätigt die Verbindung und Versionskompatibilität, keine Tabellenrechte oder Schema-Version.

## Manueller Upload

In der IDE gezielt die folgenden Dateien und Ordner auswählen.

- `index.php`, `.htaccess`, `package.json` und `LICENSE`
- `includes/`, `templates/` und `vendor/` aus `composer install --no-dev` einschließlich der Lizenztexte
- `assets/logo.png` oder ein eigenes freigegebenes Logo am gleichen Pfad
- `docs/schema.sql`, `docs/upgrade-tenant_memberships.sql` und `docs/upgrade-users.sql`
- Aus dem vom Betreiber erzeugten Produktionsbuild nur `build/css/app.css`, `build/js/app.js` und `build/js/theme.js`

Schlüssel mit `php scripts/auth.php keys` in einer privaten Konsole erzeugen. Bei lokaler Erzeugung entfällt der Upload des CLI-Skripts. Die Serverkonfiguration separat einrichten und bei Updates erhalten.

Aus dem Dokumentationsordner nur die drei genannten SQL-Dateien übertragen. Auch `private/`, lokale `.env`-Dateien, Archive, Source Maps, Tests und `node_modules/` bleiben lokal. Vor einer Weitergabe das tatsächliche Paket separat auf Lizenztexte, QR-Hinweis und Übereinstimmung mit dem zugehörigen Quellstand prüfen.

## Drittanbieter

| Auslieferung | Komponente | Nachweis und Vorgehen |
|---|---|---|
| Browser | qrcode-generator 2.0.4, MIT, Kazuhiko Arase | Einziges npm-Paket in der JS-Quellenliste. Der Build fügt den [vollständigen Hinweis](../scripts/qrcode-generator.LICENSE.txt) ein. Bei Updates Version und Copyright prüfen. |
| PHP | pragmarx/google2fa 9.1.0, MIT | `vendor/pragmarx/google2fa/LICENSE.md` beibehalten. |
| PHP | paragonie/constant_time_encoding 3.1.5, MIT | `vendor/paragonie/constant_time_encoding/LICENSE.txt` beibehalten. |
| PHP | Composer-Autoloader, MIT | `vendor/composer/LICENSE` beibehalten. |
