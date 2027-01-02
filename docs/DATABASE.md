# Datenmodell für MySQL 8.4

Das [SQL-Schema](schema.sql) enthält die Tabellen für Konten, Anlagen und Messwerte. Die [Kennzahlen](KENNZAHLEN.md) erläutern die Berechnungen.

## Installation und Nachprüfung

Der [Installer](../includes/Installer.php) liest beide Abschnitte aus schema.sql. Die Markierung `-- BEGIN HEAT PUMP SCHEMA` trennt neun Konten- und Zugriffstabellen sowie site_pages und site_settings von 15 Fachtabellen und der Ansicht hourly_kpis. Die SQL-Datei bleibt als Ganzes ausführbar. Bei Änderungen die Markierung und die Abhängigkeitsreihenfolge erhalten.

Nach dem ersten erfolgreichen Admin-Setup und beim Aufruf der Startseite als Systemadmin prüft der Installer die Objektnamen. Bei Lücken sperrt er parallele Einrichtungsläufe über GET_LOCK, liest den Bestand erneut und erstellt nur fehlende Objekte. Scheitert ein Schritt, bleiben Konto und Ersatzcodes verfügbar. Nach Korrektur der Ursache genügt ein erneuter Aufruf. Die Prüfung migriert keine Spalten und rekonstruiert keine verlorenen Messdaten.

## Manuelle Anlagenverwaltung

Anlage und erstes Gerät werden gemeinsam angelegt. Beim Schreiben wird der Mandant innerhalb der Transaktion gesperrt. Die lokale ID-Vergabe und die Prüfung des letzten Änderungsstands finden unter dieser Sperre statt. Bei konkurrierenden Änderungen das Formular neu laden. Die Geräte einer Anlage teilen Namen und Zeitzone des Standorts. Modell, Firmware und die übrigen technischen Angaben sind gerätebezogen.

Der Erfassungszeitpunkt der manuellen Angaben belegt keine rückwirkende Gültigkeit. Ein späterer Import benötigt eigene überprüfte Feldzuordnungen und eine passende Messreihe. Eine andere Messgrenze darf historische Auswertungen nicht automatisch umdeuten. Die persönliche Kurvenauswahl bleibt getrennt.

## Tabellen und Zuständigkeiten

| Tabellen | Aufgabe |
|---|---|
| site_settings | Eine globale Zeile für Titel, optionales PNG, Tageszahl zur Heizperiodenerkennung und Revision. Ohne Eintrag gelten der Pakettitel, assets/logo.png und fünf Tage. Der erste Seitenaufruf als Systemadmin ergänzt bei älteren Installationen die Spalte `season_days` per ALTER TABLE. |
| site_pages | Drei öffentliche Texte je Installation. Der Schlüssel bestimmt den Seitentitel. Die Revision verhindert das Überschreiben konkurrierender Änderungen. Bei bestehenden Installationen ergänzt der nächste Aufruf als Systemadmin Tabelle und fehlende Texte. |
| tenants, users, tenant_memberships | Global eindeutiger Benutzername, verpflichtende E-Mail, Argon2id-Hash, verschlüsselter TOTP-Schlüssel und letzter akzeptierter Zeitschritt. Systemrecht und globale Kontosperre getrennt von Rolle und Aktivstatus je Mandant. |
| user_preferences | Sprache und Zeitzone je Konto, initial de und Europe/Berlin. |
| user_sessions, user_tokens | Serverseitige Sitzungen und rotierende Daueranmeldungen. Nur Token-Hashes. Löschen der Sitzung entfernt den zugehörigen Token. |
| user_recovery_codes | Zehn einzeln verbrauchbare Hashes je Einrichtung. |
| login_ip_failures | Gleitendes Stundenfenster und Sperrende je IP-Hash. Automatische Ergänzung vor der Anmeldung. |
| login_attempts, security_events | Drosselung je IP und Benutzername sowie getrenntes Sicherheitsprotokoll für mandantenübergreifende Ereignisse. Das fachliche audit_log bleibt mandantengebunden. |
| installations, devices, data_sources | Standort mit IANA-Zeitzone, Gerät, Datenquelle |
| installation_diagrams | Je Anlage höchstens ein neu kodiertes Bild (PNG/JPEG bis 2 MiB). Der zufällige Bildschlüssel wechselt bei jedem Ersetzen. Die Grafik wird separat von der Änderungshistorie gespeichert und beim Löschen der Anlage per Fremdschlüssel entfernt. |
| installation_revisions | Fortlaufende Änderungen je Mandant und Anlage. Jeder Stand enthält die zum Speicherzeitpunkt gültigen Stammdaten der Anlage und die Angaben zum bearbeiteten Gerät. Bearbeiter, Herkunft und UTC-Erfassungszeit sind separat gespeichert. |
| measurement_series, configuration_history | Stabile Auswertungsreihe je Gerät und Messgrenze. Zuordnung der Felder zu Quelle, key, no, Einheit und Skala ab einem UTC-Zeitpunkt. Änderungen gelten bis zur nächsten Version. Bei Wechsel der Messgrenze neue Reihe anlegen. |
| imports | Ein Eintrag je Quelle und Originalhash. Privater Archivschlüssel relativ zum Mandantenverzeichnis, Header einschließlich key/no, Dateizeitraum, Parserstand, Status und Zeilenzähler |
| source_ranges | Zuordnung zusammenhängender UTC-Bereiche zu Import und Originalzeilen. Bei Lücken, Wechsel der Zuordnung oder Quelle neuen Bereich beginnen. |
| import_issues | Zeilenbereiche für Konflikte, unbekannte Felder und Zeitprobleme. Optional Gegenstelle und dokumentierte Auflösung. |
| hourly_metrics | Eine Zeile je Messreihe und UTC-Stunde, additive Kennzahlen, Abdeckung, Qualitätsbits und Versionsnummer |
| operating_events | Betriebsphasen und Meldungen mit Zeitgrenzen, Typ und Code |
| dashboards, dashboard_widgets | Ansichten pro Mitglied, stabile Widgetinstanzen mit Reihenfolge, Breite, Zeitfilter und Einstellungen |

Die SQL-Ansicht `hourly_kpis` liefert Stundenkennzahlen ohne zweite Materialisierung. Tages- und Monatsabfragen verwenden die Summen aus `hourly_metrics`. Die 79 Spalten ergeben nach Typbreiten bei belegten Feldern rund 223 Bytes je Stunde bzw. 19,53 MB je zehn Jahre mit 365 Tagen pro Reihe. Hinzu kommen InnoDB-Verwaltung, weitere Tabellen und Indizes.

## Datenimport im Web

Unter „Anlagen → Datenimport“ wählen aktive Bearbeiter oder Mandantenadmins das Gerät. Die Auswahl gilt für sämtliche Dateien des ZIP. Die Zugehörigkeit zur physischen Anlage lässt sich aus einem Header allein nicht verifizieren. Vorab die Zeitzone prüfen. Dateinamen sind keine Datenquelle.

Der Parser `trend-2` liest ein Tageslog bis 4 MiB mit höchstens 5000 Messzeilen und 256 Kanälen. ZIP bis 64 MiB mit maximal 1024 Einträgen und 512 MiB entpacktem Inhalt wird ohne Extraktion verarbeitet. Niedrigere Serverlimits gelten zusätzlich.

Vor dem ersten Schreibzugriff prüft die Anwendung alle ZIP-Einträge. Zulässig sind Ordner ohne Nutzdaten und .log-Dateien mit Lambda-Kopfzeile und numerischen Messzeilen. Als einzige Ausnahme darf oszisettings.csv beiliegen. Für diese Datei gelten dieselben Pfad-, Typ- und Größenprüfungen. Bis 64 KiB wird ihr Textanfang für die [Kurvenvorschau](OSZISETTINGS.md#kurven-importieren) geprüft. Die Originaldatei wird nicht archiviert. Nur bestätigte Kurvenplätze werden in dashboard_widgets.settings gespeichert. Andere CSV-Dateien, verschachtelte Archive, verschlüsselte Dateien, Unix-Symlinks, unsichere Pfade, doppelte Namen und unerwartete Daten in Messzeilen führen zum Abbruch. Die Anwendung liest nur gespeicherte oder Deflate-komprimierte Logs per Index mit Größenlimit und CRC-Prüfung. Das ZIP wird nicht dauerhaft abgelegt. Nur die Originalbytes geprüfter Logs gelangen unter zufälligen Namen ins private gzip-Archiv. Headertexte bleiben nicht vertrauenswürdig und werden bei der HTML-Ausgabe maskiert.

Nach der Formatprüfung sperrt eine Transaktion pro Datei den Gerätebezug und prüft die Rolle erneut. Fachliche Zeitprobleme werden pro Log behandelt. Bei einem Abbruch das ZIP erneut hochladen. Erfolgreich gespeicherte Originale werden anhand ihres Hashes erkannt. Die Anwendung benötigt ein privates Verzeichnis gemäß [README](../README.md). Je Mandant gibt es ein eigenes Unterverzeichnis. Niemals einen öffentlichen Alias darauf einrichten.

### Doppelte Stunde im Herbst

Die Ortszeit allein erlaubt keine eindeutige Zuordnung. Der Parser prüft bei einer einstündigen Rückstellung eine einzelne, lückenlose Folge von 60 Minuten mit beiden Nachbarminuten. Für Modul 1 müssen am Beginn gleichzeitig das gleitende Außenmittel um mindestens rund 0,2 K, der Vorlauf um 1 K, das Heißgas um 10 K und die Heizleistung um 2 kW springen sowie der Betriebsstatus wechseln. Am Ende müssen dieselben Signale stetig bleiben. Das sind empirische Kriterien, keine Herstellervorgabe.

Nur dann ordnet der Import den Block der zweiten Stunde ab dem UTC-Umschaltzeitpunkt zu. Die erste Stunde bleibt eine Lücke. `import_issues.inferred_standard_time` bezeichnet hier einen Hinweis zu akzeptierten Zeilen, keinen Ausschluss. Unklare Zeiten bleiben als `local_time` ausgeschlossen. Beim erneuten Hochladen eines unveränderten trend-1-Originals mit gleicher Zeitzone, genau diesem einen ausgeschlossenen Stundenblock, ohne Duplikate oder Überschneidungen, kann der Import die 60 Minuten nach Archivprüfung einmalig ergänzen.

Die Kopfzeile wird als UTF-8 oder Windows-1252 gelesen. Schlüssel und Modulnummer bestimmen die Spaltenidentität. Überlappungen werden mit den akzeptierten Bereichen der Originale verglichen. Identische Minuten werden übersprungen. Bei abweichenden Werten wird der neue Datensatz als Konflikt protokolliert, der bisherige bleibt im Index. Die Aggregation schließt die strittige Minute aus. Lücken trennen die Bereiche. Dateien ohne gültige Messzeile werden abgewiesen.

### Stunden und Ereignisse

Die Tabelle `aggregation_state` speichert je Messreihe den frühesten Beginn und das späteste Ende der noch zu verarbeitenden Importe in UTC. Der Import aktualisiert diese Grenzen zusammen mit dem Archivindex. Das gilt auch bei Konflikten und nachträglich ergänzten Winterzeitstunden. Mehrere Änderungen eines ZIP werden zu einem gemeinsamen Zeitfenster zusammengefasst.

Der erste Lauf ohne gültigen Stand oder nach einem Wechsel der Berechnungsversion verarbeitet die gesamte Reihe. Danach genügt das Änderungsfenster mit angrenzenden Stunden. Überlappende Betriebsphasen erweitern das Fenster bis zu vollständigen Ereignisgrenzen. Die unmittelbar vorhergehende Minute liefert den Ausgangszustand für Starts. Offene Phasen oder weit auseinanderliegende Änderungen können das Fenster stark vergrößern. Die Prüfung bestehender Konflikte kann weitere Archivzugriffe auslösen.

Unter Gerätesperre ersetzt die Anwendung [Stunden und Ereignisse](KENNZAHLEN.md) gemeinsam und löscht die Zeitmarkierung erst bei erfolgreichem Abschluss. Bei Fehlern bleiben die vorherigen Ergebnisse und das offene Fenster erhalten. Ein erneuter Upload eines vorhandenen Logs stößt die Verarbeitung wieder an. Ohne offene Änderungen überspringt er die Neuberechnung. Die Prüfung der Archivdateien bezieht sich auf die tatsächlich gelesenen Originale. Für eine eigenständige Archivprüfung per CLI besteht weiterhin Bedarf.

Die Vorschau fasst die Modulnamen aus allen akzeptierten Headern des Geräts zusammen. Historische Bezeichnungen können deshalb noch erscheinen. Nur ausdrücklich gewählte Heizkreis-, Warmwasser- und Puffervorschläge gehen als neue Anlagenrevision mit Herkunft trendlog in die Historie ein. Die Anwendung prüft Vorschläge und Revision beim Speichern erneut.

## Gastzugänge

Die Tabelle `guest_access` verknüpft einen zufälligen Einladungsschlüssel mit Besitzer, Datenbereich, persönlicher Ansicht und Messreihe. Sie enthält E-Mail, Passwort-Hash und eine Versionsnummer für den Sitzungswiderruf. Beim Löschen der Ansicht oder Messreihe entfallen die abhängigen Freigaben. Der erste Dashboardaufruf als Plattform-Admin ergänzt die Tabelle bei bestehenden Installationen.
