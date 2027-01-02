# Dashboard

## Stromverbrauch als Kreisdiagramm

Die Ansichten **Wärmepumpe** und **Alle Widgets** enthalten zwei getrennte Kreisdiagramme. Bei bereits angepassten Ansichten kannst du sie unter **Einstellungen → Ansichten verwalten** in halber oder voller Breite einblenden. Beide Diagramme verwenden den Dashboardzeitraum.

**WP-Strom nach Betriebszustand** verteilt die im Trendlog gemeldete elektrische Aufnahme. Das Diagramm beantwortet die Frage, in welchen Betriebsphasen die Wärmepumpe Strom aufgenommen hat. Eine Minute mit laufender Warmwasserladung beinhaltet zum Beispiel auch die Aufnahme des Verdichters. Die Zuordnung ist aus Signalen abgeleitet. Unklare Anteile bleiben im Gesamtwert enthalten.

**Strom je Anlagenteil · Schätzung** verwendet die aktive Zeit pro Ausgang und die von dir angegebene mittlere elektrische Leistung. Öffne **Anlagen → Angaben bearbeiten → Elektrische Leistungen für die Verbrauchsschätzung**. Gib pro Gerät die elektrische Aufnahme in Watt während des Betriebs an. Eine Pumpe mit 30 W und zehn Stunden Laufzeit ergibt 0,30 kWh. Lasse unbekannte Angaben leer. Die Prozentanteile beziehen sich nur auf die berücksichtigten Komponenten. Die zuletzt gespeicherten Angaben gelten auch für frühere Zeiträume.

Prüfe am Hydraulikplan, ob mehrere Ausgänge dieselbe Pumpe betreffen. Hinterlege die Leistung dann nur einmal. Bei einem Umschaltventil muss die Aktivzeit des Ausgangs zur tatsächlichen Stromaufnahme passen. Ein externer Wärmeerzeuger kann eine eigene Stromversorgung haben. Die beiden Summen sind daher **nicht addierbar**. [Berechnung und Grenzen](KENNZAHLEN.md#stromaufteilung)

## Stromkosten

Öffne **Anlagen → Angaben bearbeiten → Stromkosten und Tarifzeiten**. Gib den Arbeitspreis aus deinem Stromvertrag in Cent pro kWh an. Bei einem zeitabhängigen Preis aktiviere den Nacht- oder WP-Tarif und ergänze den zweiten Preis und beide Uhrzeiten. Für einen ganztägig gültigen WP-Tarif genügt der Normalpreis. Ohne Preis bleibt die Kostenberechnung aus.

Bei einem Zeitfenster von 22:15 bis 06:30 kostet die Minute ab 22:15 bereits den zweiten Preis. Ab 06:30 gilt wieder der Normalpreis. Die Berechnung verwendet die Ortszeit der Anlage, auch wenn dein Profil eine andere Zeitzone verwendet. Jede vorhandene, konfliktfreie Messminute zählt einmal. Fehlende Zeiten werden nicht hochgerechnet.

Die Ansichten **Wärmepumpe** und **Alle Widgets** enthalten zwei Kostenwidgets mit gemeinsamem Dashboardzeitraum. In bereits angepassten Ansichten kannst du beide unter **Einstellungen → Ansichten verwalten** aktivieren.

- **Stromkosten der Wärmepumpe** zeigt die Gesamtkosten der gemeldeten WP-Aufnahme sowie Verbrauch und Kosten je Tarif. Die Aufteilung auf Heizen und Pufferladung, Warmwasser, Abtauen, Kühlen, Bereitschaft und unklare Zustände folgt dem Stromdiagramm. Für Heizen und Warmwasser gibt es keine getrennten Stromzähler im Trendlog.
- **Stromkosten je Anlagenteil · Schätzung** verwendet die unter **Elektrische Leistungen für die Verbrauchsschätzung** eingetragenen Wattwerte und die Betriebsminuten je Tarif. Fehlende Leistungsangaben oder Signale bleiben aus der Summe heraus. Verbraucher können bereits im WP-Strom enthalten sein. Addiere die beiden Widgets daher nicht.

### Tarifwechsel erfassen

Lass den bisherigen Preis stehen. Trage unter **Weiteren Tarif hinzufügen** das Datum **Gültig ab**, den neuen Normalpreis und gegebenenfalls das neue Nachtfenster mit Preis ein. Speichere die Anlage. Die Anwendung sortiert die Einträge nach Datum. Mit **Tarif beim Speichern entfernen** kannst du einen irrtümlich erfassten Eintrag löschen.

Jeder Tarif gilt ab 00:00 Uhr am Standort der Anlage bis zum nächsten Wechsel. Auch bei einem Nachtfenster über Mitternacht gelten ab diesem Zeitpunkt die neuen Preise und Zeiten. Ein Tarif ohne Datum deckt die Zeit vor dem ersten datierten Eintrag ab. So bleiben auch bisherige Einstellungen gültig. Pro Startdatum ist nur ein Eintrag möglich.

Beide Kostenwidgets berücksichtigen alle Wechsel im ausgewählten Zeitraum. Fehlt vor dem ersten Tarif ein Preis, wird der betroffene Verbrauch separat ausgewiesen und die Kostensumme als Teilbetrag gekennzeichnet. Die Schätzung verwendet weiterhin die aktuell hinterlegten Geräteleistungen. Grundpreise und gesonderte Zählerkosten sind nicht enthalten. Die Summen werden vor der Rundung auf Cent berechnet.

## Temperatur-Heatmap

Öffne **Heizbetrieb** oder **Alle Widgets**. In einer bereits angepassten Ansicht kannst du die Heatmap unter **Einstellungen → Ansichten verwalten** einblenden. Wähle eine Temperatur und bestätige mit **Anzeigen**. Das Kalendermenü bestimmt den Zeitraum.

Heatmap und Temperaturverlauf prüfen jeden Kanal für ihren jeweiligen Widgetzeitraum. Ohne gültigen Wert steht neben dem Namen ein Ausrufezeichen anstelle des Auswahlfeldes. Mit der Maus, per Tastaturfokus oder durch Antippen erscheint „Keine Werte vorhanden“. Bei einem nicht erreichbaren Minutenarchiv gibt es dafür einen eigenen Hinweis. In der Heatmap ist eine Temperatur wählbar, im Verlauf sind mehrere möglich.

Zur Wahl stehen Außenluft, Vorlauf und Rücklauf der Wärmepumpe, Vorlauf und Sollvorlauf von Heizkreis 1 sowie die oberen und unteren Temperaturen von Puffer und Warmwasserspeicher.

Die Spalten zeigen die Stunden in deiner Profilzeitzone. Bis 63 Tage steht jede Zeile für einen Tag, danach für eine oder mehrere Wochen ab dem ersten angezeigten Tag. Jede Zelle mittelt die Temperaturen der jeweiligen Stunde nach gültigen Messsekunden. Bei der Zeitumstellung werden doppelte Stunden zusammengefasst. Fehlende Werte bleiben von 0 °C unterscheidbar.

Die feste Farbskala reicht von Dunkelblau unter −20 °C bis Dunkelrot über 40 °C. Dazwischen werden die Stundenmittel für die Farbe auf ganze Grad gerundet. Die Wertetabelle und die Zellhinweise zeigen weiterhin die Messwerte mit zwei Nachkommastellen. Mit der Maus, per Berührung oder mit Tab und Pfeiltasten kannst du einzelne Zellen erkunden. Ohne JavaScript erscheint die Wertetabelle.

## CSV-Export pro Widget

Mit **CSV** oben rechts exportierst du die aktuelle Auswahl für Temperaturverlauf, Heatmap, Zeitabschnitte, Betriebsphasen, Pufferdaten, Tagesdetails des Jahresbetriebs sowie die drei Berichte Zeitvergleich, Monatsbilanz und Jahresverbrauch. Kompakte Kennzahlen, Statuskarten und kurze Zusammenfassungen bleiben ohne Export. Auch eingeklappte Tabellen sind enthalten. Bei Betriebsphasen und Pufferdaten kennzeichnen Messkanal und Einheit die einzelnen Reihen. Die Datei entsteht im Browser mit UTF-8, Semikolon und Dezimalkomma. Fehlende Tabellenwerte bleiben leer, gemessene Nullen erhalten.

## Zeitraum pro Widget

Temperaturverlauf, Detailtabelle, Heatmap, Betriebszeiten und Verdichterlast, Pufferladung und Energiemanagement sowie die fünf Diagnosewidgets bieten einen eigenen Zeitraum. Kompakte Kennzahlen, Stromdiagramme und Stromkostenkarten folgen dem Dashboardzeitraum.

Öffne bei Widgets mit eigener Zeitraumwahl unter der Überschrift das Kalendermenü. **Wie Dashboard** übernimmt wieder den übergeordneten Filter. Eine eigene Auswahl bleibt beim Wechsel des Dashboardzeitraums erhalten. Der Link zur Seite enthält die Einstellungen, sodass du eine bestimmte Kombination als Lesezeichen speichern kannst. Die Einstellungen gehören nicht zur gespeicherten Widget-Anordnung.

| Auswahl | Auswertung |
|---|---|
| Letzte 7, 14 oder 30 Tage | 168, 336 oder 720 Stunden bis zum Ende der jüngsten importierten Stunde |
| Letzter Monat | Vollständiger Kalendermonat vor dem jüngsten Messdatum in Profilzeit |
| Jahr | Kalenderjahr in Profilzeit, zunächst das jüngste importierte Jahr |
| Heizperiode | Erkannte Heizperiode der gewählten Anlage, zunächst die jüngste |
| Laufende Heizperiode | Offene Heizperiode bis zum letzten Messtag |
| Vorherige Heizperiode | Jüngste abgeschlossene Heizperiode |

Bei mehreren Jahren oder Heizperioden erscheint unter dem Widgetmenü ein zweites Auswahlfeld. Wähle den gewünschten Eintrag und bestätige mit **Anzeigen**. Andere Widgets behalten ihre Zeiträume. Die Schnellzugriffe auf die laufende und vorherige Heizperiode bleiben verfügbar.

Fehlt eine passende Periode, meldet das Widget dies. Die anderen Widgets bleiben bedienbar. Die Detailtabelle hat einen eigenen Filter. Für den direkten Vergleich mit einer Kennzahl wähle in der Tabelle **Wie Dashboard**. Die Statuskarten zeigen weiterhin die letzte Logmessung.

Im Menü navigierst du mit den Pfeiltasten sowie Pos1 und Ende. Escape schließt das Menü und setzt den Fokus zurück auf den Auslöser.

Das eingekreiste i öffnet die Erklärung des jeweiligen Widgets. Schließen ist über die Schaltfläche oder Escape möglich. Energie, Arbeitszahl und Detailtabelle erklären bei ungeprüfter Strommessung, wie sich separat erfasste Verbraucher auf die Auswertung auswirken.

## Kennkarten

Die Ansicht enthält bis zu 14 einzeln konfigurierbare Messwidgets mit gemeinsamem Dashboard-Zeitraum und das zeitunabhängige Widget **Anlage**. Über den Angaben zu Modell, Firmware, Hydraulikschema, Heizkreisen, Speichern und Strommessung erscheint das Schemabild. Eine eigene Grafik aus der Anlagenverwaltung ersetzt das automatisch erzeugte Schema und lässt sich in Originalgröße öffnen. Gäste sehen immer das automatisch erzeugte Schema ohne Anlagen- und Gerätenamen oder Modulbeschriftungen. Technische Freitexte sind bei Freigabe des Widgets sichtbar. Unter **Ansichten verwalten** lassen sich alle Karten einzeln anordnen, ein- und ausblenden. Die sechs Arbeitszahlskalen belegen standardmäßig je ein Drittel, die acht Kennzahlen je ein Viertel. Alle diese Karten unterstützen Viertel-, Drittel- und Halbbreite. Das Widget „Arbeitszahl“ der Standardansicht belegt standardmäßig ein Viertel und maximal die Hälfte. Anlage unterstützt halbe und volle Breite.

### Arbeitszahlen für Heizen, Warmwasser und Gesamt

Die Skalen zeigen tatsächlich gemessene Arbeitszahlen für den gewählten Zeitraum, keinen normierten Prüfstandswert. Jede Arbeitszahl ist die Summe der Nettowärme geteilt durch die Summe der WP-Stromaufnahme derselben gültigen Minuten. Negative Wärme bleibt erhalten. Der Zeiger endet an der Skala, die Zahl bleibt ungekürzt. Ohne positive Stromsumme erscheint ein Strich. Zwölf Segmente bilden einen Farbverlauf von Rot über Gelb zu Grün. Die Skalenwerte und die rote Nadel richten sich nach dem gewählten Maximum. Die Farben dienen der Orientierung. Bei einer Arbeitszahl von null zeigt die graue Skala den Zeiger auf null. Bei fehlenden Messpaaren oder fehlendem Stromverbrauch bleibt der Zeiger ausgeblendet. **Einstellungen → Allgemein → Maximum der Arbeitszahl-Skala** gilt für alle Konten. Vorgabe 8, ganze Zahlen von 1 bis 100.

Heizen umfasst auch die Pufferladung. Warmwasser und Heizen nutzen die Zustands- und Pumpensignale wie in der Monatsbilanz. Eine eigene Arbeitszahl pro Heizkreis, Pumpe oder Speicher ist ohne getrennte Messpaare nicht belastbar. Gesamt nutzt alle Messpaare der Stundenaggregation, einschließlich Abtauen, Bereitschaft und nicht zuordenbarer Zeiten. Es ist kein Mittelwert der beiden anderen Anzeigen.

### Heizarbeitszahlen nach Außentemperatur

Drei weitere Widgets vergleichen Heizminuten unter 0 °C, von 0 bis unter 10 °C und ab 10 °C. Maßgeblich ist die gemessene Außentemperatur derselben Minute. Die Berechnung verwendet je Klasse die Summe der Nettowärme und den Stromverbrauch der gemeinsamen Messminuten. Pufferladung zählt mit, Warmwasser und Abtauung bleiben außen vor. Fehlende Außentemperaturen beeinflussen die allgemeine Heizarbeitszahl nicht.

Die unveränderten Ansichten **Kennkarten** und **Heizbetrieb** zeigen nur Klassen mit positiver gepaarter Stromsumme. In gespeicherten Ansichten lassen sich die Karten einzeln ergänzen und bleiben bei fehlenden Werten mit einem Strich sichtbar. Die drei Klassen sind Vergleichsbereiche, keine Heizgrenzen.

### Arbeitszahl Heizen und Außentemperatur pro Tag

Unter **Heizbetrieb** zeigt die orange Linie die Heizarbeitszahl aus gemeinsamen Messminuten und die blauen Balken die mittlere Außentemperatur aller gültigen Minuten. Beide verwenden den Dashboardzeitraum und die Tage der Profilzeitzone. Eine fehlende oder nicht positive Stromsumme unterbricht die Linie. Offene Punkte und blassere Balken kennzeichnen unvollständige Tage. Hoch- und Tiefwert berücksichtigen nur volle Tage mit lückenloser Außentemperatur und vollständigen Messpaaren der erkannten Heizminuten. Die Tabelle enthält die Tageswerte für den CSV-Export.

### Auffälligkeiten im Messverlauf

Direkt aufeinanderfolgende Warnungen mit gleichem Titel erscheinen in einer Zeile. Das gilt auch für Hinweise zu Sollunterschreitungen. Warnungen und Hinweise bleiben getrennt. Die Details ordnen jeden Abschnitt seinem Vorgang zu. Die Zeile nennt die Anzahl, den Zeitraum vom ersten bis zum letzten Auftreten und die insgesamt betroffenen Minuten. Pausen zählen nicht mit, überlappende Minuten nur einmal. Unter **Details** stehen die einzelnen Zeiträume, Dauern und Messwerte. Für Sollunterschreitungen zählt der Kopf die Vorgänge, für andere Meldungen die Einzelereignisse.

Die **Auswertung** listet Auffälligkeiten im Dashboardzeitraum nach Schweregrad und Beginn. Das Widget zeigt höchstens die ersten 1.000 Ereignisse. Für weitere Einträge den Zeitraum eingrenzen. Die Zähler umfassen alle Treffer. Die Zeiten beziehen sich auf archivierte Messungen. Die folgenden Grenzen sind vorläufige Prüfregeln und keine Herstellervorgaben.

- **Kritisch** kennzeichnet den Reglerstatus 4. Details enthalten die verfügbare Fehlernummer.
- **Heizkreis unter Soll** – Ab 5 K unter dem Sollwert desselben Kreises über mindestens 60 zusammenhängende Heizminuten erscheint ein Hinweis. Ab insgesamt 120 bestätigten Minuten im selben Vorgang oder mindestens 7 K während 60 aufeinanderfolgender Heizminuten wird der Vorgang zur Warnung. Der Titel nennt die tatsächlich erreichten Schwellen je Vorgang. Die angezeigte Dauer enthält nur bestätigte Abschnitte. Unter Details stehen je Abschnitt die letzte Messung, die größte Abweichung und die längste zusammenhängende Zeit ab 7 K.
- **Zusammenfassung** – Nach Wechsel der Betriebsart oder des Sollwerts bleiben 15 Minuten Anlaufzeit unberücksichtigt. Bestätigte Abschnitte mit maximal 30 Minuten Pause gehören zusammen, sofern die Heizkreispumpe durchläuft, gültige Messungen vorliegen und ausschließlich Heizen oder Abtauen erkannt wird. Ein Sollwertsprung von mehr als 0,1 K je Minute oder eine Abweichung unter 5 K nach dem Anlauf trennt die Vorgänge. Das Pumpensignal allein belegt keinen tatsächlichen Wärmebedarf.
- **Heizkreis über Soll** – Es erscheint bei mindestens 5 K über Soll während 60 Heizminuten eine Warnung.
- Weitere Warnungen betreffen eine um mindestens 2 K umgekehrte Spreizung über 15 Minuten, 20 Minuten Verdichterbetrieb mit Stromaufnahme ohne positive Wärmeabgabe, 15 Minuten mit Wärmeabgabe und 0 kW Stromaufnahme, weniger als 1 K Temperaturanstieg oben im Speicher nach einer Stunde Warmwasserladung sowie vier abgeschlossene Verdichterläufe unter zehn Minuten innerhalb von zwei Stunden.
- **Hinweise** betreffen einen Außentemperatursprung ab 5 K pro Minute, drei Abtaustarts in zwei Stunden oder eine um mindestens 20 % gesunkene Tagesarbeitszahl im Heizbetrieb. Der Vergleich mit den vorherigen 30 Kalendertagen verwendet Klassen von jeweils 5 K für Außenluft und WP-Vorlauf. Beide Vergleichsgruppen brauchen mindestens sechs Heizstunden und eine positive Stromsumme.
- Lücken zwischen Messungen und ungültige Werte zuvor aktiver Kanäle sind Hinweise, ab 60 Minuten Warnungen. Konflikte werden aus der Messreihe ausgeschlossen. Eine Lücke unterbricht laufende Dauerprüfungen.

### Kennzahlen im Zeitraum

Die acht Kacheln verwenden den Aufbau des RRZE-StatTile mit Bezeichnung, Hauptwert, Einheit und ergänzender Angabe. Umsetzung in PHP und Sass ohne WordPress-Laufzeit. Strom und Nettowärme werden jeweils auf 24 gültige Messstunden bezogen. Die Kosten zeigen bei vollständiger Tarifabdeckung den gewichteten Preis und Kosten pro 24 erfasste Stromstunden. Die Außentemperatur zeigt Mittelwert und Extremwerte.

Für die Verdichterlaufzeit je Start werden Laufzeit und Starts ohne Abtaubetrieb verwendet. Starts erfordern zwei benachbarte Messminuten. Die Minute vor dem Zeitraum dient allein zur Erkennung des ersten Übergangs. Heizstunden und Starts je Tag beziehen sich auf die erfassten Minuten, normiert auf 24 Stunden. Der Anteil beim Abtauen ist der Anteil am WP-Strom. Bei Lücken sind Tagesmittel nur für die erfasste Zeit repräsentativ.

## Ansichten verwalten

Für einen Gast eine eigene Kopie anlegen und unter **Konto → Gastzugänge** freigeben. Änderungen an dieser Kopie werden auch für zugeordnete Gäste sichtbar.

Die Startseite öffnet **Standard**. Über die Reiter wechselst du die Ansicht mit dem aktuellen Zeitraum. Die Vorgaben sind je Konto und Wärmepumpe anpassbar.

| Ansicht | Reihenfolge und Zweck |
|---|---|
| Standard | Energie, Arbeitszahl, Laufzeit und Abdeckung, danach Temperaturen und Detailtabelle |
| Kennkarten | Bis zu sechs Arbeitszahlskalen, acht Kennzahlen und die aktuellen Anlagendaten |
| Anlagenstatus | WP, Außenluft, Energiemanager, Heizkreis, Warmwasser, Puffer und Jahresbetriebsleiste |
| Wärmepumpe | Status und Energiemanager, Laufzeit, Last, Abtauen, Spreizung, Betriebsphasen, Lauf- und Stillstandszeiten, Quellenspreizung, Temperaturhub, Heißgas und Abtaudauer, Temperaturverlauf, Zuordnung der gemeldeten Aufnahme und geschätzte Anteile jeweils mit Kosten |
| Heizbetrieb | Heizkreisstatus, Vorlauf, Außenluft, Tagesdiagramm, Heizarbeitszahlen nach Außentemperatur, Temperaturverlauf mit Sollwert, Heatmap und Abtaudauer |
| Warmwasser | Speicherstatus, Temperatur, Ladezeit und Kurven der Speicherfühler mit Sollvorlauf |
| Puffer | Nur bei „Pufferspeicher vorhanden? Ja“ in der letzten Anlagenrevision. Status, Temperaturen, Vergleich mit dem E-Manager, Kurven und Heatmap |
| Auswertung | Jahresverbrauch mit Kosten, Zeitvergleich, Monatsbilanz mit CSV und Lauf- und Stillstandszeiten |
| Alle Widgets | Alle Karten in der Reihenfolge ihres ersten Auftretens in den Vorgaben |

Unter **Einstellungen → Ansichten verwalten** stellt „Alle Standardansichten zurücksetzen“ nach Bestätigung die Vorgaben für die ausgewählte Messreihe des angemeldeten Kontos wieder her. Eigene Kopien und importierte Kurvenansichten bleiben erhalten. Bei ausgeblendeter Pufferansicht bleiben die einzelnen Pufferwidgets weiterhin auswählbar.

1. Öffne als Anlagenbesitzer **Konto → Ansichten verwalten**, als Plattform-Admin **Einstellungen → Ansichten verwalten**. Wähle Wärmepumpe und Ansicht und klicke auf **Auswahl öffnen**. Setze einen Haken neben jedem gewünschten Widget. Entferne den Haken zum Ausblenden. Mindestens ein Widget muss sichtbar bleiben. Auch in „Alle Widgets“ kannst du einzelne Widgets deaktivieren. Neue Widgettypen erscheinen dort automatisch.
2. Wähle die Breite und ordne die Widgets über die Pfeile an. **Ansicht speichern** übernimmt die Auswahl für dein Konto. Auch ausgeblendete Widgets behalten Breite und Position. **Im Dashboard anzeigen** öffnet die Ansicht.
3. Für eine eigene Ansicht gib einen Namen ein und wähle **Als Kopie anlegen**. Eine eigene Ansicht kannst du umbenennen oder nach Bestätigung löschen. Bei den vorgegebenen Ansichten kannst du gespeicherte Änderungen zurücksetzen.

## Weitere Zeitraumstatistiken

Die folgenden Karten sind in „Alle Widgets“ und den jeweiligen Fachansichten verfügbar. Bereits gespeicherte persönliche Auswahlen bleiben erhalten. Die Berechnung verwendet die vorhandenen Stundenwerte. Mittelwerte sind nach gültigen Messsekunden gewichtet, Minima und Maxima stammen aus den jeweiligen Minutenwerten.

| Widget | Berechnung |
|---|---|
| Außentemperatur | Mittelwert und Extremwerte des Außensensors in °C |
| Temperaturspreizung | Vorlauf minus Rücklauf der Wärmepumpe in K, nur gleichzeitige Wertepaare über alle Betriebsarten |
| Verdichterlast | Modulation in Prozent während des Betriebs, ohne Stillstand |
| Abtauvorgänge | Minuten mit WP-Status 10, beobachtete Starts und Anteil an der Zeit mit gültigem Status |
| Puffertemperaturen | Obere und untere Fühlertemperatur in °C mit getrennten Erfassungszeiten |

## Anlagenbetrieb im Jahresverlauf

Die UptimeBar steht in **Anlagenstatus** und **Alle Widgets**. Bereits angepasste Ansichten ergänzt du unter **Einstellungen → Ansichten verwalten**. Wähle im Widget ein Kalenderjahr und bestätige mit **Anzeigen**. Die Auswahl ist unabhängig vom allgemeinen Zeitraum. Standard ist das jüngste importierte Jahr.

Jede Zeile zeigt einen Monat, jeder Block einen Tag in der Profilzeitzone. Zeige auf einen Tag oder tippe ihn an, um die Dauer der einzelnen Zustände zu sehen. Über **Tagesdetails und Sperrzeiten** sind die Angaben auch per Tastatur erreichbar.

| Farbe | Bedeutung |
|---|---|
| Schwarz | Mindestens eine Minute mit Stör- oder Alarmsperre (WP-Status 30 oder 31). Eine Warnung oder Datenlücke allein belegt keinen Ausfall. |
| Rot | Heizbetrieb abgeleitet aus WP-Status 5, 6 oder 7, aktiver Heizkreis- oder Pufferladepumpe und ausgeschalteter Warmwasserladung. |
| Grün | Anderer Normalbetrieb einschließlich Bereitschaft, Warmwasserbereitung, Kühlung und Abtauen. |
| Grau | Nur inaktive Zustände oder keine verwertbaren Daten. Dazu gehören auch Tage außerhalb des Importzeitraums. |

Die erste zutreffende Farbe der Tabelle bestimmt den Tagesblock. Auch kurze Sperren bleiben dadurch sichtbar. Für die Verfügbarkeit zählen die Minuten im Normal- und Heizbetrieb geteilt durch alle Minuten mit bekanntem Zustand. Die Datenabdeckung steht separat daneben. Unbekannte Zustände und Importkonflikte zählen als fehlend. Unterbrechungen trennen Sperrphasen. Die Leiste wertet das Minutenarchiv aus und kann bei großen Archiven einige Sekunden zum Laden benötigen.

## Anlagenstatus

Öffne **Anlagenstatus** oder füge einzelne Karten über **Einstellungen → Ansichten verwalten** hinzu. Alle Statuswerte stammen aus derselben letzten konfliktfreien Minute der ausgewählten Messreihe. Der Zeitstempel neben „Letzte Logmessung“ steht in deiner Profilzeit. Erst ein neuerer Import liefert aktuellere Werte. Der Zeitraumfilter gilt für die Statistiken und entfällt bei reinen Statusansichten.

| Karte | Quelle im Trendlog | Angaben |
|---|---|---|
| Heizsystem | ambient | Außenluft, Stunden- und Tagesmittel, Vorhersage |
| Wärmepumpe | heatpump | Ablaufstatus, Vorlauf, Rücklauf, Heizleistung, COP, Energiequelle, Verdichterlast und Meldungen |
| Heizkreis | circuit | Sollvorlauf, Vorlauf, Rücklauf, Pumpe, Mischercode und Raumtemperatur |
| Warmwasser | boiler | Speichertemperaturen, Sollvorlauf, Ladeausgang und Zirkulation |
| Puffer | buffer | Speichertemperaturen, Sollvorlauf und Ladepumpe |
| E-Manager | emanager | Smart Meter, elektrische Aufnahme und Sollleistung in kW |

Die Zuordnung folgt dem [Feldkatalog](FIELD-CATALOG.md). Mehrere Module einer Art bleiben nach Nummer getrennt. Nicht exportierte Kanäle entfallen. Ein Strich steht für einen fehlenden oder ungültigen Wert. Unbekannte Zustände bleiben als Zahl sichtbar. Der Sollvorlauf ist keine Speichertemperaturgrenze. Ein Pumpenrating liefert keinen Durchfluss.

Der Heizkreis zeigt die zeitgewichteten Mittelwerte für Vorlauf und Sollvorlauf von Heizkreis 1. Im Temperaturdiagramm kannst du einzelne Heizkreise vergleichen. Die Warmwasseransicht mittelt die obere und untere Speichertemperatur jeweils über gültige Messzeiten. Die Ladezeit und belegten Starts stammen aus dem Ladeausgang. Daraus lässt sich kein separater Stromverbrauch ableiten.

## Widgets anordnen

Die Pfeile unter **Einstellungen → Ansichten verwalten** verschieben ein Widget um eine Position in der Lesereihenfolge. Kennzahlkarten mit kurzer Verlaufslinie und kleiner Tabelle bieten nur ¼ und ⅓ Breite an. Ältere größere Einstellungen erscheinen als ⅓. Statuskarten bieten zusätzlich ½ und volle Breite. Temperaturverlauf, Heatmap, Kreisdiagramme und Detailtabelle erlauben halbe und volle Breite. Auf kleinen Bildschirmen werden die Karten automatisch breiter.

Mit JavaScript stehen die Schaltflächen auch per Tabulatortaste und Eingabetaste zur Verfügung. **Ansicht speichern** sichert die Konfiguration geräteübergreifend in den Tabellen `dashboards` und `dashboard_widgets`. Der Dashboardzeitraum ist die Voreinstellung für die Statistikwidgets.

Bei nur einer sichtbaren Wärmepumpe mit Stundenwerten zeigt das Dashboard direkt deren Statistik und nennt Anlage und Gerät als Text. Die Geräteauswahl erscheint erst bei mehreren auswertbaren Wärmepumpen, auch wenn sie zur selben Anlage gehören.

## Zeitanzeige

Die Zeitzone unter „Konto“ → „Profil und Zeitzone“ gilt für Zeitstempel im Dashboard, in der Anlagenhistorie, in der Sitzungsübersicht und in der Benutzerverwaltung. Bei der Zeitumstellung unterscheiden (1) und (2) die erste und zweite gleichlautende Uhrzeit. Import und Erkennung der Heiztage verwenden weiterhin die Ortszeit der Anlage. Bei abweichender Profilzeitzone zeigt das Dashboard die Grenzen der Heizperiode mit umgerechneten Uhrzeiten. Kalendertage mit Grenzen zwischen zwei UTC-Stunden sind aus den Stundenwerten nicht exakt auswertbar.

## Jahr und Heizperiode

**Jahr** beginnt am 1. Januar in der Profilzeitzone. Wähle das Kalenderjahr und dann „Anzeigen“. Das jüngste Jahr endet mit dem letzten importierten Tag, frühere Jahre am 31. Dezember. Fehlende Stunden vor dem ersten Import im Kalenderjahr zählen als Datenlücke.

**Heizperiode** blendet sofort die erkannten Perioden der gewählten Wärmepumpe ein. Wähle eine Periode und bestätige mit „Anzeigen“. Die jüngste Periode steht oben. Ohne erkannte Periode bleibt der Selektor mit einem Hinweis deaktiviert.

Die Erkennung nutzt den höchsten gültigen Sollvorlauf von Heizkreis 1 je Stunde (`circuit.2`). Ein positiver Wert genügt als Hinweis auf einen Heiztag. Das ist eine Schätzung, denn die Logs enthalten keine eindeutige Heizanforderung. Verdichterbetrieb kann auch der Warmwasserbereitung dienen. Eine laufende Heizkreispumpe allein kann kurze Umwälzungen einschließen.

Unter **Einstellungen → Allgemein → Heizperiode** legen Systemadmins eine gemeinsame Anzahl von 1 bis 365 Tagen für alle Anlagen fest. Standard sind fünf Tage. Änderungen wirken beim nächsten Abruf auch auf frühere Zeiträume. Ein erneuter Import ist nicht erforderlich.

Die eingestellte Anzahl aufeinanderfolgender Heiztage bestätigt den ersten als Beginn. Liegt er am Archivanfang, kann der tatsächliche Beginn früher liegen. Ebenso viele vollständig mit Sollwert null belegte Tage bestätigen rückwirkend den letzten Heiztag als Ende. Ein fehlender oder unvollständiger Tag ohne positiven Wert unterbricht die Zählung. Lokale Tage können 23, 24 oder 25 Stunden haben. Ohne bestätigtes Ende bleibt die Periode bis zum letzten Messtag offen.

## Startseite

Die Startseite zeigt das Dashboard, `?page=account` öffnet das Konto. Das Systemwidget prüft abgeschlossene Importe mit mindestens einer angenommenen Zeile in aktiven Mitgliedschaften. Systemrechte allein geben keinen Einblick. Ohne aktuelle Stundenwerte zeigt die Seite einen Hinweis zum Datenimport.

## Erste Übersicht

Der Dashboardfilter gilt für alle Widgets ohne eigene Zeitraumauswahl außer Statuskarten. Voreingestellt sind die Messreihe mit der jüngsten Stunde und 30 Tage. Unter **Einstellungen → Allgemein → Dashboard → Standardzeitraum** können Systemadministratoren für alle Konten 24 Stunden, 7 Tage, 30 Tage, Jahr, Heizperiode oder Gesamt auswählen. Jahr und Heizperiode beziehen sich auf den jüngsten verfügbaren Eintrag. Ein ausdrücklich gewählter Zeitraum hat Vorrang. Einen eigenen Zeitraum mit Start- und Enddatum wählst du direkt im Dashboard. Feste Zeitfenster enden am Ende der jüngsten Messstunde und enthalten auch vollständig fehlende Stunden im Nenner. Die Anzeige verwendet die Profilzeitzone. Ein Abschnitt von 24 Stunden kann bei einer Zeitumstellung zu einer anderen Ortszeit enden.

| Widget | Hauptwert | Ergänzende Angaben |
|---|---|---|
| Energie | Nettowärme in kWh | Bruttowärme, negativer Anteil und WP-Strom |
| Arbeitszahl | Quotient der gepaarten Energiesummen | Gemeinsame Wärme, Strom und Zeitabdeckung. Ohne positiven Nenner ist kein Quotient verfügbar. |
| Verdichterlaufzeit | Betriebsstunden | Belegte Starts, Anteil an der gültigen Statuszeit und Statusabdeckung |
| Datenqualität | Zeitliche Abdeckung | Fehlende Minuten, Stunden mit auffälligen Kanälen und abgeleiteter Zeit |

Die Detailtabelle enthält die Werte der Verläufe. Bei 24 Stunden zeigt sie einzelne Stunden, bei sieben und 30 Tagen Abschnitte von je 24 Stunden, im Gesamtzeitraum bis zu 24 Abschnitte mit ganzzahligen Stundengrenzen. Der letzte Abschnitt kann kürzer sein. Unvollständige Abschnitte unterbrechen die Verläufe der ersten drei Karten. Die Datenqualität zeigt auch Lücken. Die Auswertung trennt Mandant, Gerät, Messreihe und Berechnungsversion gemäß [Kennzahlen](KENNZAHLEN.md).

## Temperaturverlauf

Öffne **Temperaturen auswählen**, markiere die gewünschten Messreihen und bestätige mit **Auswahl anzeigen**. Diagramm, Detailanzeige und Tabelle verwenden dieselbe Auswahl. Sie bleibt beim Zeitraumwechsel in der URL erhalten. **Standard wiederherstellen** zeigt wieder Außenluft, WP-Vorlauf und WP-Rücklauf. Das gilt auch bei leerer Auswahl.

Je nach Logheader kannst du weitere Messreihen kombinieren.

| Anlagenteil | Temperaturen |
|---|---|
| Heizkreise | Vorlauf, Rücklauf, Sollvorlauf, Raumtemperatur über 5 und 60 Minuten |
| Puffer | Oben, unten und Sollvorlauf |
| Brauchwasser | Oben, unten, Sollvorlauf, Zirkulation und Frischwasser |

Die Modulnummer unterscheidet mehrere Heizkreise oder Speicher. Ein Kanal im Logheader garantiert keine gültigen Messwerte. Fehlende Reihen werden ausdrücklich genannt. Für zusätzliche Kanäle außerhalb der Stundenaggregation prüft die Anwendung das Minutenarchiv. Bei nicht ausgewählten Kanälen genügt der erste gültige Wert. Das kann bei langen Zeiträumen länger dauern.

Ab 30 Tagen oder einem vollständigen Kalendermonat zeigt die untere Zeitachse nur das Datum mit Jahreszahl. Maßgeblich ist der Zeitraum des Widgets. Die Tabelle und die Detailanzeige einzelner Messpunkte enthalten weiterhin die Uhrzeit.

Alle Temperaturen werden in °C angezeigt. Bis einschließlich 720 Stunden wird jede Stunde einzeln dargestellt. Bei längeren Zeiträumen fasst die Ansicht ganze 24-Stunden-Blöcke ab dem Filterbeginn zu höchstens 720 Punkten zusammen. Der letzte Abschnitt kann kürzer ausfallen. Die Berechnung gewichtet jeden Sensor mit seiner eigenen gültigen Messdauer.

Fehlende Werte unterbrechen die Linie. Teilweise erfasste Abschnitte erscheinen als einzelne Punkte und sind in der Tabelle mit einem Stern markiert. Maus, Touch und Pfeiltasten zeigen die Werte am jeweiligen Zeitpunkt an. Esc schließt die Anzeige. Ohne JavaScript bleibt die Tabelle verfügbar.

## Eigener Zeitraum

Start- und Enddatum zählen jeweils vollständig in der Profilzeitzone. Gleiche Daten wählen einen einzelnen Kalendertag aus. Die Vorbelegung umfasst die letzten sieben Kalendertage mit dem jüngsten Messtag als Enddatum. Die Auswertung reicht bis zur lokalen Mitternacht nach dem Enddatum. Auch bei einer Zeitumstellung zählt die tatsächliche Tagesdauer.

Für einen Tag zeigt die Tabelle einzelne Stunden, für bis zu 31 Tage lokale Kalendertage und darüber zusammengefasste Tagesgruppen. Bei ungültigen oder leeren Bereichen bleiben die Filter zur Korrektur sichtbar. Fallen die äußeren Tagesgrenzen zwischen volle UTC-Stunden, weist die Anwendung auf die fehlende Genauigkeit hin. Die Auswertung von Teilstunden aus dem Archiv steht noch aus.

## Vergleich und Betriebsphasen

Die Jahresberichte verwenden das im Dashboard unter Jahr ausgewählte Kalenderjahr, sonst das jüngste Messjahr. Monatsbilanz und Jahresverbrauch erlauben außerdem jeweils eine eigene Jahreswahl. Die Tagesgrenzen folgen der Profilzeit. Arbeitspreise gelten in Anlagenzeit. Über **CSV** oben rechts exportierst du den jeweiligen Bericht für das ausgewählte Kalenderjahr. Der Jahresverbrauch enthält nach Dezember eine Summenzeile für Strom, Kosten und erfasste Stunden. Die Summen beruhen auf ungerundeten Messwerten. Bei unvollständiger Tarifabdeckung bleibt die Kostensumme offen. Die Monatsbilanz blendet Betriebsarten ohne einen einzigen auswertbaren Wert im ausgewählten Jahr auch im CSV-Export aus. Messwerte von null bleiben sichtbar. Die Arbeitszahl wird aus den Energiesummen gemeinsam erfasster Minuten berechnet. Für die Zuordnung zu Betriebsarten gelten die Regeln des Stromdiagramms. Starts beziehen sich auf den tatsächlichen Verdichterstart und werden der dann erkannten Betriebsart zugeordnet. Ein Wechsel der Betriebsart allein zählt nicht als Start.

Der Zeitvergleich bezieht sich auf den letzten verfügbaren Messtag, dessen Kalendervortag, den zugehörigen Monat, das Jahr und den gesamten Datenbestand. Die Schaltfläche **CSV** oben rechts exportiert alle sichtbaren Betriebsarten mit Messgröße und Zeitraumüberschriften in eine gemeinsame Datei. Betriebsarten ohne auswertbaren Wert im gesamten Bestand entfallen. Gemessene Nullwerte bleiben sichtbar. Die zweite Kopfzeile nennt das jeweilige Tagesdatum, den abgekürzten Monat mit Jahr oder das Kalenderjahr. Die Kosten enthalten weder Grundpreis noch Ersatzwerte für fehlende Monate. Für einen Vergleich mit Gas oder Öl wären zusätzliche Tarife und Nutzungsgrade erforderlich.

„Betriebszeiten und Verdichterlast“ zeigt je Kanal das Maximum pro Abschnitt und die letzten 50 Phasen im gewählten Zeitraum. Über einen kürzeren Zeitraum lassen sich ältere Starts einzeln prüfen. Eine Lücke trennt Phasen. Der erste aktive Wert nach einer Lücke belegt keinen Start. Modulation und Schaltausgänge beschreiben Ansteuerungen, keine gemessenen Motorleistungen.

## Aussagegrenzen und zusätzliche Kennzahlen

Die 52 bekannten Kanäle enthalten keine eingestellte Hysteresekurve. Eine beobachtete Differenz zwischen Ein- und Ausschalttemperaturen hängt auch von Betriebsart, Ladebedingungen und Fühlerposition ab. Der Puffer-Sollvorlauf ist kein Schwellwert des Speicherfühlers.

„Pufferladung und Energiemanagement“ stellt Sollvorlauf, Temperaturen oben und unten, Ladeausgang, Smart Meter sowie WP-Aufnahme und WP-Sollleistung auf derselben Zeitachse dar. Die Spuren sind einzeln skaliert. Für eine Zuordnung zur PV fehlen bestätigte Zählerrichtung, PV-Erzeugung und ein eindeutiger Ladegrund. Auch zeitgleiches Einspeisen allein belegt keine PV-bedingte Sollwertanhebung.

## Diagnose des Wärmepumpenbetriebs

Alle fünf Widgets stehen in **Wärmepumpe** und **Alle Widgets**. Bereits angepasste Fachansichten behalten ihre Auswahl. Neue Karten lassen sich über **Einstellungen → Ansichten verwalten** hinzufügen. Jedes Widget hat eine eigene Zeitraumwahl und kann in halber oder voller Breite angezeigt werden.

| Widget | Auswertung | Zusätzlich sichtbar in |
|---|---|---|
| Quellenspreizung | Eintritt minus Austritt der Energiequelle in K | – |
| Temperaturhub im Kältekreis | Kondensations- minus Verdampfungstemperatur in K | – |
| Heißgastemperatur nach Last | Temperatur in °C bei laufendem Verdichter | – |
| Abtaudauer nach Außentemperatur | Dauer in Minuten je 5-Grad-Klasse beim Start | Heizbetrieb |
| Lauf- und Stillstandszeiten | Verteilung vollständiger Verdichterphasen nach Dauer | Auswertung |

Die Balken vergleichen die Anzahl der gültigen Minuten oder Phasen mit der häufigsten Klasse. Die Tabellen nennen Mittelwert, Minimum und Maximum. Klassen ohne Messungen entfallen. Siehe [Berechnungsregeln](KENNZAHLEN.md#diagnose-des-wärmepumpenbetriebs).
