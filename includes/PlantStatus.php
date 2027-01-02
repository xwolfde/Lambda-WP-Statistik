<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Trendlog values are already scaled. Keep distinct module numbers apart. */
final class PlantStatus {
    public const TITLES = [
        'status_ambient'=>'Heizsystem', 'status_heatpump'=>'Wärmepumpe', 'status_circuit'=>'Heizkreis',
        'status_boiler'=>'Warmwasser', 'status_buffer'=>'Puffer', 'status_emanager'=>'E-Manager',
    ];
    private const FIELDS = [
        'ambient'=>[
            0=>['Außentemperatur','°C'], 1=>['Mittelwert 1 h','°C'], 2=>['Mittelwert 24 h','°C'],
            3=>['Vorhersage 24 h','°C'], 4=>['Luftfeuchte Prognose','%'],
        ],
        'heatpump'=>[
            21=>['WP-Status','state'], 0=>['Vorlauf','°C'], 1=>['Rücklauf','°C'],
            17=>['Heizleistung','kW'], 16=>['COP',''], 2=>['Eintritt Energiequelle','°C'],
            11=>['Verdichterlast','%'], 19=>['Meldestatus','level'], 20=>['Fehlernummer','code'],
        ],
        'circuit'=>[
            2=>['Sollvorlauf','°C'], 0=>['Vorlauf','°C'], 1=>['Rücklauf','°C'],
            3=>['Heizkreispumpe','switch'], 4=>['Mischer · Code','code'], 5=>['Raumtemperatur 5 min','°C'],
        ],
        'boiler'=>[
            0=>['Temperatur oben','°C'], 1=>['Temperatur unten','°C'], 2=>['Sollvorlauf','°C'],
            3=>['Ladeausgang','switch'], 4=>['Zirkulation','°C'], 5=>['Zirkulationspumpe','switch'],
        ],
        'buffer'=>[
            0=>['Temperatur oben','°C'], 1=>['Temperatur unten','°C'],
            2=>['Sollvorlauf','°C'], 3=>['Ladepumpe','switch'],
        ],
        'emanager'=>[
            0=>['Smart Meter','kW'], 1=>['Stromaufnahme WP','kW'], 2=>['Sollleistung WP','kW'],
        ],
    ];
    private const CODES = [
        'switch'=>['Aus','Ein'],
        'level'=>['Keine Meldung','Meldung','Warnung','Alarm / Fehler','Störung'],
        'state'=>[0=>'Initialisierung',1=>'Referenzfahrt',2=>'Wiederanlaufsperre',3=>'Bereit',4=>'Pumpenstart',
            5=>'Verdichterstart',6=>'Vorregelung',7=>'Regelung',9=>'Kühlen',10=>'Abtauen',20=>'Anhalten',
            30=>'Störsperre',31=>'Alarmsperre / Fehler',40=>'Fehlerrücksetzung'],
    ];

    public static function modules(array $columns, array $values): array {
        $raw = $modules = [];
        foreach ($columns as $i => $column) {
            $raw[$column['family']][(int) $column['no']][$column['key']] = trim($values[$i + 1] ?? '');
        }
        foreach (self::FIELDS as $family => $fields) {
            foreach ($raw[$family] ?? [] as $no => $channels) {
                foreach ($fields as $index => [$label, $unit]) {
                    $value = $channels[$family . '.' . $index] ?? null;
                    if ($value !== null) {
                        $modules['status_' . $family][$no][] = [$label, $unit, self::display($value, $unit)];
                    }
                }
            }
        }
        return $modules;
    }

    private static function display(string $raw, string $unit): ?string {
        $value = (float) $raw;
        if (!is_numeric($raw) || !is_finite($value) || abs($value) > 1000000
            || in_array($value, [-300.0,-327.68], true)
            || ($unit === '°C' && ($value < -100 || $value > 200))
            || ($unit === '%' && ($value < 0 || $value > 100))) {
            return null;
        }
        if ($unit === 'code' || isset(self::CODES[$unit])) {
            $code = (int) $value;
            if ((float) $code !== $value) {
                return null;
            }
            $name = self::CODES[$unit][$code] ?? null;
            return $name === null ? (string) $code : $name . ' (' . $code . ')';
        }
        return rtrim(number_format($value, $unit === '%' ? 0 : 2, ',', '.') . ' ' . $unit);
    }
}
