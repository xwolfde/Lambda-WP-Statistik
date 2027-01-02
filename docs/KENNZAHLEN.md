# Kennzahlen der Trendlogs

## Stromaufteilung

Beide Diagramme verwenden die archivierten Minuten der ausgewählten Messreihe innerhalb der UTC-Grenzen des Zeitfilters. Sie lesen nur angenommene Zeilenbereiche, prüfen die Archivprüfsummen und überspringen ungelöste Konflikte. Lücken werden nicht aufgefüllt.

1. **Betriebszustand.** Je Minute wird die gültige Aufnahme aus `emanager.1` Nr. 2 in kW mit 60.000 multipliziert und auf ganze Wattsekunden gerundet. Bei mehreren Wärmepumpen im Header wird die gemeinsame Aufnahme wie beim Energiewidget ausgelassen. Status 10 und 9 kennzeichnen Abtauen und Kühlen. Bei inaktivem Verdichter fallen Status 2, 3 und 20 unter Bereitschaft oder Nachlauf. In den Zuständen 5, 6 und 7 gilt ein aktiver Warmwasser-Ladeausgang ohne aktive Pufferladung als Warmwasser. Bei sicher ausgeschalteter Warmwasserladung und aktiver Heizkreis- oder Pufferpumpe zählt die Minute zum Heizkreis bzw. Puffer. Der Rest bleibt nicht zuordenbar. Ein paralleler Heizkreis zählt bei Warmwasserladung nicht nochmals. Die Summe aller Anteile geteilt durch 3.600.000 ergibt kWh.
2. **Komponenten.** Je Modulnummer wird bei positivem Rating bis 100 Prozent die Laufzeit von Verdichter, Energiequellenmotor, Heizungsladepumpe und Frischwasserpumpe gezählt. Für Heizkreispumpe, Pufferladepumpe, Warmwasser-Ladeausgang, Zirkulationspumpe und externen Wärmeerzeuger zählen binäre Einschaltsignale. Die tatsächliche elektrische Aufnahme lässt sich aus einem Rating allein nicht ermitteln. Die Schätzung multipliziert aktive Minuten mit den konfigurierten Watt und teilt durch 60.000. Die Werte werden im jeweiligen Anlagenstand gespeichert. Ohne gültiges Signal oder Leistung entfällt der Anteil. Mehrere Komponenten können parallel laufen.

## Stundenwerte

Die Anwendung liest die akzeptierten Archivbereiche in UTC-Reihenfolge und bildet daraus Stundenwerte und Ereignisse.

- Die Zuordnung folgt dem [Feldkatalog](FIELD-CATALOG.md) mit Modulnummer 1 und E-Manager 2. Bei mehreren Wärmepumpen im Header wird die gemeinsame elektrische Leistung ausgelassen. Die elektrische Messgrenze bleibt mit Bit 16 als ungeprüft markiert.
- Die vorläufigen Filter verwerfen −300 und −327,68, negative WP-Aufnahme, Temperaturen außerhalb −100 bis 200 °C, Modulation außerhalb 0 bis 100 % sowie unbekannte Zustände. Für den Geräte-COP wird bei laufendem Verdichter und positiver Aufnahme vorläufig nur der Bereich größer null bis einschließlich 20 ausgewertet. Das ist eine Plausibilitätsannahme, keine Herstellergrenze. Die Arbeitszahl verwendet ausschließlich die Leistungsintervalle.
- Ohne belegtes Anforderungssignal bleibt die Heizkreis-Sollabweichung leer. Temperaturen und Sollwert werden einzeln aggregiert. Ungültige Kanäle verhindern nur abhängige Berechnungen. Bei ungelösten Zeilenkonflikten entfällt die gesamte strittige Minute. Vollständig fehlende Stunden bleiben ohne Datenzeile.
- Die zweite, aus Messverläufen abgeleitete Herbststunde erhält Bit 8. Bei Lücken endet eine aktive Phase am Ende der letzten belegten Minute mit Bit 1. Am Archivende bleibt ihr Ende offen. Stufen und Nummern werden als getrennte Ereignisse gespeichert. Ein aktiver Zustand ohne belegten Übergang erhält Bit 32 und zählt nicht als Start.

## Zeitbasis und Qualität

Pro Mandant, Gerät, Messreihe und voller UTC-Stunde gibt es höchstens eine Zeile. Intervalle schließen den Beginn ein und das Ende aus. Im ersten Rechenmodell repräsentiert ein gültiger Minutenwert 60 Sekunden ab Zeitstempel. Das ist eine Schätzung, solange die genaue Abtastsemantik nicht bestätigt ist. Lücken nicht auffüllen. Unklare Ortszeiten als Importproblem sichern. Bestätigte doppelte Herbststunden über ihren unterschiedlichen UTC-Bezug trennen.

Für lokale Kalendertage beide Tagesgrenzen separat in UTC umrechnen. Die Solldauer kann 23, 24 oder 25 Stunden betragen. Vollständige UTC-Stunden summieren, angeschnittene Randstunden aus dem Archiv berechnen. Bei fehlenden Stunden bleibt die Solldauer unverändert. Ohne gültige Daten ist die Kennzahl NULL. Keine Lücke als Stillstand werten.

- `observed_s` zählt eindeutige Sekunden mit zugeordneter Zeile. Die Gültigkeit jedes Kanals und die gemeinsame Gültigkeit zweier Kanäle separat zählen.
- `quality_flags` ist eine kombinierbare Bitmaske. Version 1 verwendet 1 für Zeitlücke, 2 für ungültige Werte, 4 für Quellenkonflikt, 8 für Zeitunsicherheit, 16 für unbestätigte Messgrenze und 32 für unbekannten Ereignisbeginn. Probleme ohne eindeutige Zeit bleiben in `import_issues`.
- `calc_version` bezeichnet den Regelstand. Bei Änderungen betroffene Perioden neu berechnen. Keine inkompatiblen Versionen oder Messgrenzen zusammenfassen. Die Ansicht zeigt Rechenergebnisse samt Flags. Die Anwendung muss unsichere Zuordnungen kennzeichnen oder die Anzeige unterdrücken.

## Energie und Effizienz

Vorläufige Eingänge sind thermische Leistung `heatpump.17` und elektrische WP-Aufnahme `emanager.1` in kW. Das Smart Meter ist kein Ersatz für die WP-Aufnahme. Pro Messreihe die passende Modulnummer konfigurieren. Eine summierte WP-Aufnahme darf nicht mehreren Pumpen einzeln zugerechnet werden.

Je Intervall gilt E in Wattsekunden = Leistung in kW × 1.000 × gültige Sekunden. Die Summen sind ganzzahlig. Erst für die Ausgabe durch 3.600.000 teilen und runden.

| Kennzahl | Bildung aus den Stundenfeldern |
|---|---|
| Bruttowärme | Positive Anteile in `heat_positive_ws` summieren |
| Negative Wärme | Negative Anteile mit Vorzeichen in `heat_negative_ws` summieren. Nicht pauschal als Abtauverlust interpretieren. |
| Nettowärme | Summe beider Wärmeanteile einschließlich negativer Werte |
| WP-Strom | Summe `electric_ws` für gültige nichtnegative Aufnahmeleistung |
| Arbeitszahl | Summe `paired_heat_ws` geteilt durch Summe `paired_electric_ws`. Beide Summen umfassen exakt dieselben gültigen Intervalle, auch bei gültiger Nullleistung. Bei Nenner null oder fehlender gemeinsamer Zeit kein Wert. |
| Abdeckung | Summe von `observed_s`, `heat_s`, `electric_s` bzw. `paired_s` geteilt durch die jeweilige Solldauer. Mit der Arbeitszahl immer die gemeinsame Abdeckung anzeigen. |
| Durchschnittliche Leistung | Wattsekunden durch die gültigen Sekunden der Größe und durch 1.000 teilen. |

Die Arbeitszahl für Tag, Monat und Jahr wird jeweils neu aus den Energiesummen berechnet. Der Mittelwert des Geräte-COP ist eine eigene Kennzahl. Eine Teilperiode mit Lücken ausdrücklich kennzeichnen.

## Temperaturen, COP und Modulation

Jedes Präfix besitzt vier Felder. `_s` enthält die gültigen Sekunden, `_sum_x100s` die zeitgewichtete Summe in Hundertsteln mal Sekunden und `_min_x100` sowie `_max_x100` die Extremwerte in Hundertsteln. Bei fehlender Messung sind Dauer und Summe null und die Extremwerte SQL-NULL. Über mehrere Stunden gilt Mittel = Summe der gewichteten Werte geteilt durch 100 und die Summe gültiger Sekunden. Minimum und Maximum über alle gültigen Extremwerte bilden und durch 100 teilen.

| Präfix | Quelle oder Berechnung | Einheit |
|---|---|---|
| ambient | ambient.0 | °C |
| flow, return | heatpump.0, heatpump.1 | °C |
| spread | WP-Vorlauf minus Rücklauf im selben Intervall | K |
| circuit_flow, circuit_target | circuit.0, circuit.2 | °C |
| circuit_error | HK-Ist minus HK-Soll bei aktiver Anforderung und gültigem Wertepaar | K |
| dhw_top, dhw_bottom | boiler.0, boiler.1 | °C |
| buffer_top, buffer_bottom | buffer.0, buffer.1 | °C |
| cop | heatpump.16 bei laufendem Verdichter und positiver Aufnahme, nur plausible Werte | dimensionslos |
| modulation | heatpump.11 während Verdichterbetrieb | % |

Für Differenzen zuerst die gültigen Wertepaare bilden. Keine Differenz aus getrennten Stundenmitteln. Eine fehlende oder unbestätigte Heizanforderung schließt die Sollabweichung aus. Fehlwertmarker, unbekannte Codes und Überläufe vor der Berechnung behandeln.

## Laufzeiten und Ereignisse

| Gruppe | Vorläufiges Aktivsignal | Kennzahlen |
|---|---|---|
| Verdichter | heatpump.11 größer null | Laufzeit, Starts, Modulationsmittel |
| Abtauung | heatpump.21 gleich 10 | Dauer, Beginn, Anzahl |
| Warmwasser | boiler.3 gleich 1 | Aktive Zeit und Einschaltungen des Ladeausgangs. Tatsächliche Warmwasserbereitung erst nach Prüfung der Hydraulik zuordnen. |
| Alarm | heatpump.19 gleich 3 | Alarmdauer und Beginn. Codes 1, 2 und 4 separat als Meldung, Warnung und Störung erfassen. |

Nur ein belegter Wechsel von inaktiv zu aktiv zählt als Start. Den vorherigen gültigen Zustand über Datei- und Stundengrenzen fortführen. Nach einer Lücke oder bei erstem aktivem Wert Beginn als unsicher markieren. Dauer stundenweise aufteilen, Start nur einmal zählen. In `operating_events` zusammenhängende Intervalle mit Typ und Rohcode speichern. Meldestufe und wechselnde Fehlernummer getrennt betrachten. Keine Zahl der Logzeilen als Zahl der Ereignisse ausgeben. Für mittlere Zyklusdauer nur vollständige Ereignisse verwenden.

## Diagnose des Wärmepumpenbetriebs

Die fünf Widgets lesen je gemeinsamem Zeitfenster einmal die konfliktfreien Archivminuten für Modul 1. Temperaturen außerhalb von −100 bis 200 °C werden verworfen. Zeitgleiche Paare sind erforderlich. Der Gesamtmittelwert gewichtet jede gültige Minute bzw. jede vollständige Phase gleich.

- Für die Quellenspreizung gilt heatpump.2 minus heatpump.3, für den Temperaturhub heatpump.5 minus heatpump.4. Heißgas stammt aus heatpump.8. Die Lastklassen von heatpump.11 sind jeweils unten offen und oben geschlossen, von über 0 bis 20 % bis zur letzten Klasse über 80 bis 100 %. Sämtliche Betriebsarten bei laufendem Verdichter zählen. Negative Differenzen bleiben erhalten.
- Abtauen entspricht heatpump.21 mit Status 10. Die Außentemperatur ambient.0 bei Beginn legt die Klasse fest. Beispielsweise fällt −1 °C in die Klasse von −5 bis unter 0 °C. Bei fehlender Starttemperatur entfällt die Phase.
- Verdichterlauf entspricht positiver Modulation bis 100 %, Stillstand dem Wert 0. Die Dauerklassen beginnen bei 1, 5, 15, 30, 60 und 120 Minuten. Lauf und Stillstand werden getrennt gruppiert.
- Für beide Dauerstatistiken müssen ein Wechsel am Anfang und ein Wechsel am Ende lückenlos belegt sein. Eine Nachbarminute vor und nach dem Zeitfenster kann den Wechsel bestätigen. Die Phase selbst muss vollständig innerhalb des Zeitfensters liegen. Ungültige Zustände und Zeitlücken trennen die Beobachtung.
