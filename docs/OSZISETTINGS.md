# Kurvenauswahl aus dem Reglerexport

Die Datei `oszisettings.csv` ist optional. Tageslogs können auch ohne Kurvenauswahl importiert werden.

## Kurven importieren

1. Öffne als Mandantenadmin **Anlagen → Angaben bearbeiten** an der gewünschten Wärmepumpe. Speichere offene Formularänderungen zuerst. Wähle im separaten Upload die Datei `oszisettings.csv` und dann **Kurvenauswahl prüfen**. Alternativ lege sie den Tageslogs im ZIP bei. Der übliche Exportordner mit oder ohne @ ist zulässig.
2. Unter **Anlagen → Datenimport** erscheint die Vorschau. Die Anwendung vergleicht jeden Platz mit den Logspalten derselben Wärmepumpe. Bei fehlenden Logs kannst du die Tageslogs in derselben Sitzung nachreichen. Ein erneuter Kurvenimport ersetzt die offene Vorschau. Ohne eindeutige Zuordnung bleibt der Platz von der Übernahme ausgeschlossen.
3. Die Vorschau zeigt je Temperatur die gültigen Messminuten der letzten 168 Stunden bis zum Ende der letzten Importstunde. Öffne die erkannten Temperaturen im Dashboard, um den Verlauf zu prüfen. Größen mit anderer Einheit wie Heizleistung erscheinen nur in der Vorschau.
4. Als Systemadmin kannst du die gewünschten Kurven markieren und unter einem neuen Namen als persönliche Ansicht mit dem Widget Temperaturverlauf speichern. Die Kurven folgen der Reihenfolge der Datei. Die Diagramme verwenden Projektfarben. Beim erneuten Import zeigt der Vergleich abweichende Plätze gegenüber bereits gespeicherten Auswahlen. Bestehende Ansichten bleiben erhalten.

Die Vorschau speichert nur geprüfte Textfelder in der Sitzung. Die bestätigten Plätze einschließlich ihrer Farb- und ID-Rohwerte stehen in den Einstellungen des Temperaturwidgets. Die Originaldatei und ihr Binärrest werden nicht archiviert. Eine unlesbare oder mehrdeutige Begleitdatei erzeugt einen Hinweis. Gültige Logs werden weiterhin verarbeitet, sofern das ZIP die allgemeinen Sicherheitsgrenzen einhält.
