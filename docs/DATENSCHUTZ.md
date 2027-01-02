# Datenzugriff und Aufbewahrung

## Wer darf welche Daten sehen und übertragen?

- Der Plattform-Admin verwaltet Konten und Bereiche. Messwerte und Bildabruf erfordern eine aktive Zuordnung. Die Speicherprüfung liefert nur Summen.
- Anlagenbesitzer ändern und löschen eigene Anlagen. CSV und JSON übertragen die aktuellen Angaben samt Leistungen und Tarifhistorie. Die Exporte lassen Messdaten, Bilder, Konten, frühere Bearbeitungsstände und Freigaben aus. Der Import erzeugt eine neue Anlage.
- Bestehende Bearbeiter können Trendlogs importieren. Lesekonten behalten ihre bisherigen Leserechte. Beide sind von der Anlagenübertragung ausgeschlossen.
- Gäste erhalten eine persönliche Ansicht für eine Messreihe. Zeiträume und freigegebene Widget-CSV sind verfügbar. Die E-Mail-Einladung enthält einen Link. Den Versand und mögliche Protokollierung von URL-Parametern beim Hoster prüfen. Widerruf entfernt die Freigabe und wirkt beim nächsten Abruf. Bereits verteilte Dateien bleiben beim Empfänger.

## Datenlebenszyklus

| Daten | Verhalten |
|---|---|
| Konto, Profil, Faktoren, Rechte | Bleiben bei Sperre und Mandantenlöschung erhalten, soweit sie das globale Konto betreffen. Die Sperre widerruft Sitzungen. Die Selbstlöschung entfernt das Konto samt Sitzungen, Anmeldeschlüsseln, Ersatzcodes und persönlichen Einstellungen. |
| Anlagendaten, Revisionen, Trendlogs, Statistiken | Keine automatische Alterslöschung. Bewusste Anlagen- oder Mandantenlöschung entfernt die zugehörigen Datensätze. Nach SQL-Abschluss werden die registrierten Archivdateien entfernt. Warnungen auf Restdateien nachprüfen. |
| Eigenes Schemabild | Eine Grafik je Anlage. Ersetzen, Zurücksetzen oder Löschen der Anlage entfernt den bisherigen Datenbankinhalt. |
| Technische Löschreferenz | Das Mandantenprotokoll reserviert gelöschte Anlagen- und Gerätekennungen bis zur Mandantenlöschung. Es enthält auch die handelnde Konto-ID. |
| Sicherheitsereignisse | Standard 90 Tage über `AUTH_AUDIT_DAYS`. Beim erfolgreichen regulären Login werden ältere Ereignisse bereinigt, ebenso abgelaufene Anmeldeschlüssel und inaktive oder abgelaufene Sitzungen ohne gültigen Schlüssel. Ohne Login keine garantierte Löschung am Stichtag. |
| Fehlversuche | IP-Hash und weitere Anmelde-Hashwerte bleiben potenziell zuordenbar. IP-Zählfenster und Sperre jeweils eine Stunde. Bereinigung älterer IP-Einträge bei Anmeldevorgängen in Blöcken bis 500. Weitere Zähler älter als 15 Minuten werden beim regulären Login bereinigt. |
| Browser | Sitzungskennung lambda_sid, optional lambda_keep bis 30 Tage. Der Farbmodus lambda-theme bleibt lokal bis zur Änderung oder Löschung. |
| Backups, PHP-Sitzungsdateien, Webserver- und Mailprotokolle | Fristen und Zugriff außerhalb der Anwendungsdatenbank mit dem Hoster klären. Nach Wiederherstellung zwischenzeitliche Löschungen und Widerrufe erneut berücksichtigen. |

Unter **Einstellungen → Systemverwaltung → Speicherbelegung prüfen** werden Daten und Indizes aus MySQL geschätzt und registrierte Archivdateien auf Abruf summiert. Fehlende oder nicht sicher prüfbare Dateien werden ausgewiesen. Nicht registrierte Dateien, sonstiger Webspace und Backups fehlen in dieser Summe. Die Warnung bei 500 MB Datenbank oder 50 GB Archiv löscht nichts. Vor großen Importen zusätzlich den Gesamtverbrauch beim Hoster prüfen.

## Selbstlöschung

Unter Konto → Konto löschen sind aktuelles Passwort und ein frischer TOTP- oder Ersatzcode erforderlich, auch im vertrauten Netzwerk. Die Freigabe ist an Konto und Sitzung gebunden und gilt fünf Minuten. Der zweite Schritt zeigt Datenbereiche, Anlagennamen und die Anzahl von Archivdateien und Gastzugängen. Der Benutzername und die Bestätigung müssen stimmen. Bei vorhandenen Anlagen ist eine weitere Bestätigung erforderlich.

Vor dem Löschen prüft die Anwendung Berechtigungen und Umfang erneut. Bei weiteren oder inaktiven Zuordnungen wird der Vorgang zur manuellen Klärung abgebrochen. Nur ausschließlich selbst verwaltete Bereiche kommen infrage. Auch frühere Systemkonten mit gesetztem Systemrecht sind ausgeschlossen.

Die Datenbankänderungen für alle Bereiche bilden eine Transaktion. Die Archivprüfung findet vor dem Abschluss statt. Erst danach löscht die Anwendung die geprüften Dateien und meldet etwaige Reste. Beim Wiederherstellen von Sicherungen muss der Betreiber zwischenzeitliche Löschungen und Widerrufe erneut berücksichtigen. Sicherheitsereignisse einschließlich der numerischen Löschreferenz bleiben bis zur regulären Bereinigung bestehen.
