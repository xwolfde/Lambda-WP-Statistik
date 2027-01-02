<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class BufferPower extends Timeline {
    protected const INFO = 'Die Diagramme teilen sich die Zeitachse. Jeder Balken zeigt den Mittelwert der gültigen Minuten. Bei der Ladepumpe entspricht der Wert dem Anteil eingeschalteter Minuten. Der Sollvorlauf ist die Vorgabe für den Vorlauf beim Laden. Vorzeichen und Messpunkt des Smart Meters hängen vom Anschluss ab. Die Daten belegen weder eine PV-Einspeisung noch die Ursache einer Sollwertänderung.';
    protected const PEAK = false;
    protected const BODY = 'buffer-power';
    private const SIGNALS = [
        'buffer.2:1'=>['Puffer-Sollvorlauf','°C'],
        'buffer.0:1'=>['Puffer oben','°C'],
        'buffer.1:1'=>['Puffer unten','°C'],
        'buffer.3:1'=>['Ladepumpe aktiv','%'],
        'emanager.0:2'=>['Smart Meter','kW'],
        'emanager.1:2'=>['WP-Aufnahme','kW'],
        'emanager.2:2'=>['WP-Sollleistung','kW'],
    ];

    public function collect(iterable $samples, int $start, int $end, int $step): array {
        $series = [];
        foreach (self::SIGNALS as $id => [$label,$unit]) {
            $series[$id] = compact('label','unit') + ['bins'=>[]];
        }
        foreach ($samples as [$stamp,$fields,$header]) {
            if ($header !== null) {
                $positions = [];
                foreach ($header as $i => $column) {
                    $id = $column['key'] . ':' . $column['no'];
                    if (isset(self::SIGNALS[$id])) {
                        $positions[$id] = $i + 1;
                    }
                }
            }
            if ($stamp < $start || $stamp >= $end) {
                continue;
            }
            foreach ($positions as $id => $index) {
                if (!is_numeric($fields[$index] ?? null)) {
                    continue;
                }
                $v = (float) $fields[$index];
                if (in_array($v, [-300.0,-327.68], true) || abs($v) > 1000000
                    || ($series[$id]['unit'] === '°C' && ($v < -100 || $v > 200))
                    || ($id === 'emanager.1:2' && $v < 0)) {
                    continue;
                }
                if ($id === 'buffer.3:1') {
                    if (!in_array($v, [0.0,1.0], true)) {
                        continue;
                    }
                    $v *= 100;
                }
                $this->record($series[$id], intdiv($stamp - $start, $step), $v);
            }
        }
        return $series;
    }
}
