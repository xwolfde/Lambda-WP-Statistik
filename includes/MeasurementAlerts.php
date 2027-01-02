<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Evaluate ordered, conflict-free trend minutes. Times are UTC, ends exclusive. */
final class MeasurementAlerts {
    private const LIMIT = 1000;
    private const CHANNELS = [
        'flow'=>'WP-Vorlauf', 'return'=>'WP-Rücklauf', 'ambient'=>'Außentemperatur',
        'dhw_top'=>'Warmwasserspeicher oben', 'electric'=>'Stromaufnahme', 'heat'=>'Wärmeleistung',
        'modulation'=>'Verdichtermodulation', 'state'=>'Betriebszustand', 'level'=>'Reglerstatus',
    ];
    private array $open = [];
    private array $events = [];
    private array $seen = [];
    private array $counts = [0,0,0];
    private array $history = [];
    private array $groups = [];
    private int $time;
    private ?int $last = null;

    public function __construct(private int $start, private DateTimeZone $zone) {
    }

    private static function value(array $fields, ?int $index, float $min = -100, float $max = 200): ?float {
        if ($index === null || !is_numeric($fields[$index] ?? null)) {
            return null;
        }
        $v = (float) $fields[$index];
        return $v >= $min && $v <= $max && $v !== -300.0 && $v !== -327.68 ? $v : null;
    }

    private function record(int $severity, string $title, int $from, int $until, string $detail, array $extra = []): void {
        if ($until <= $this->start) {
            return;
        }
        $from = max($from, $this->start);
        $this->counts[$severity]++;
        $this->events[] = compact('severity','title','from','until','detail') + $extra;
        if (count($this->events) >= 2 * self::LIMIT) {
            $this->order();
        }
    }

    private function deficit(int $no, ?array $episode): void {
        if ($episode) {
            $this->record($episode['severity'], "Heizkreis $no bleibt unter Soll", $episode['from'], $episode['until'],
                $episode['items'][0]['detail'], $episode);
        }
    }

    private function order(): void {
        usort($this->events, self::compare(...));
        $this->events = array_slice($this->events, 0, self::LIMIT);
    }

    private static function compare(array $a, array $b): int {
        return [$a['severity'],$a['from']] <=> [$b['severity'],$b['from']];
    }

    private function finish(string $id): void {
        [$from,$minutes,$severity,$title,$detail,$until] = $this->open[$id];
        unset($this->open[$id]);
        if ($until - $from >= 60 * $minutes) {
            if ($severity === 2 && str_starts_with($id, 'invalid:') && $until - $from >= 3600) {
                $severity = 1;
            }
            $this->record($severity, $title, $from, $until, $detail);
        }
    }

    private function hit(string $id, int $minutes, int $severity, string $title, string $detail, ?int $from = null): void {
        $this->open[$id] ??= [$from ?? $this->time,$minutes,$severity,$title,$detail,0];
        $this->open[$id][4] = $detail;
        $this->open[$id][5] = $this->time + 60;
    }

    private function compareDays(int $start, int $end): void {
        $cutoff = (new DateTimeImmutable('@' . $start))->setTimezone($this->zone)->modify('-30 days')->getTimestamp();
        foreach ($this->history as $stamp => $values) {
            if ($stamp < $cutoff) {
                unset($this->history[$stamp]);
            }
        }
        foreach ($this->groups as $key => [$minutes,$heat,$electric]) {
            if ($minutes < 360 || $electric <= 0 || $start < $this->start) {
                continue;
            }
            $prior = array_column($this->history, $key);
            $input = array_sum(array_column($prior, 2));
            if ($input <= 0 || array_sum(array_column($prior, 0)) < 360) {
                continue;
            }
            $baseline = array_sum(array_column($prior, 1)) / $input;
            $actual = $heat / $electric;
            if ($baseline > 0 && $actual <= .8 * $baseline) {
                $this->record(2, 'Heizarbeitszahl gesunken', $start, $end,
                    $key . ' · ' . number_format($actual, 2, ',') . ' gegenüber ' . number_format($baseline, 2, ',')
                    . ' in den 30 Vortagen. Mindestens 20 % niedriger, je mindestens sechs Heizstunden.');
            }
        }
        $this->history[$start] = $this->groups;
        $this->groups = [];
    }

    public function scan(iterable $samples): array {
        $split = new EnergySplit();
        $next = 0;
        $previous = $run = $modeStart = null;
        $short = $ice = $water = $targets = [];
        $iceMinutes = [];
        $deficits = [];
        $channels = self::CHANNELS;
        $expected = array_flip($channels);
        foreach ($samples as [$t,$fields,$header]) {
            if ($header !== null) {
                $split->header($header);
                $map = HourlyMetrics::positions($header);
                $circuits = [];
                foreach ($header as $i => $column) {
                    if ($column['family'] === 'circuit') {
                        $circuits[$column['no']][$column['key']] = $i + 1;
                    }
                }
            }
            $this->time = $t;
            if ($t >= $next) {
                if ($next) {
                    $this->compareDays($day, $next);
                }
                $date = (new DateTimeImmutable('@' . $t))->setTimezone($this->zone)->setTime(0, 0);
                $day = $date->getTimestamp();
                $next = $date->modify('+1 day')->getTimestamp();
            }
            $mode = $split->add($fields);
            $v = [];
            foreach ($channels as $name => $label) {
                [$min,$max] = match ($name) {
                    'electric'=>[0,1000000], 'heat'=>[-1000000,1000000],
                    'modulation'=>[0,100], 'state'=>[0,40], 'level'=>[0,4], default=>[-100,200],
                };
                $v[$name] = self::value($fields, $map[$name], $min, $max);
            }
            $outside = $v['ambient'];
            $flow = $v['flow'];
            $heat = $v['heat'];
            $power = $v['electric'];
            if ($mode === 'heating' && isset($outside,$flow,$heat,$power)) {
                $band = 'Außen ab ' . (floor($outside / 5) * 5) . ' °C, Vorlauf ab ' . (floor($flow / 5) * 5) . ' °C (je 5 K)';
                $this->groups[$band] ??= [0,0,0];
                $this->groups[$band][0]++;
                $this->groups[$band][1] += $heat;
                $this->groups[$band][2] += $power;
            }
            if ($t < $this->start) {
                continue;
            }
            if ($this->last !== null && $this->last + 60 !== $t) {
                foreach (array_keys($this->open) as $id) {
                    $this->finish($id);
                }
                $gap = ($t - $this->last - 60) / 60;
                $this->record($gap >= 60 ? 1 : 2, 'Messreihe unterbrochen', $this->last + 60, $t,
                    "$gap Minuten ohne eindeutige Messwerte. Fehlende oder widersprüchliche Daten sind ausgeschlossen.");
                $previous = $run = $modeStart = null;
                $short = $ice = $water = $targets = $iceMinutes = [];
            }
            $this->last = $t;
            foreach ($channels as $name => $label) {
                $this->channel($label, $v[$name]);
            }
            if ($v['level'] === 4.0) {
                $number = self::value($fields, $map['number'], 1, 65535);
                $this->hit('fault:' . $number, 1, 0, 'Regler meldet eine Störung',
                    'Wärmepumpe · Status 4' . ($number ? " · Fehlernummer $number" : ''));
            }
            if ($previous && isset($outside,$previous['ambient']) && abs($outside - $previous['ambient']) >= 5) {
                $this->hit('jump', 1, 2, 'Außentemperatur springt', "Von {$previous['ambient']} auf $outside °C in einer Minute. Grenze 5 K.");
            }
            if (($previous['mode'] ?? null) !== $mode) {
                $modeStart = $t;
                $water = $targets = [];
            }
            $stable = $mode === 'heating' && $t - $modeStart >= 900;
            foreach (array_diff_key($targets, $circuits) as $no => $old) {
                unset($targets[$no]);
            }
            foreach ($circuits as $no => $indices) {
                $expected["Heizkreis $no Vorlauf"] = $expected["Heizkreis $no Sollvorlauf"] = $expected["Heizkreis $no Pumpe"] = true;
                $target = self::value($fields, $indices['circuit.2'] ?? null);
                $actual = self::value($fields, $indices['circuit.0'] ?? null);
                $pump = self::value($fields, $indices['circuit.3'] ?? null, 0, 1);
                $this->channel("Heizkreis $no Vorlauf", $actual);
                $this->channel("Heizkreis $no Sollvorlauf", $target);
                $this->channel("Heizkreis $no Pumpe", $pump);
                $deficits[$no] ??= new HeatingDeficit();
                $ready = $stable && isset($targets[$no]) && $targets[$no][0] === $target && $t - $targets[$no][1] >= 900;
                $this->deficit((int) $no, $deficits[$no]->minute($t, $mode, $pump, $target, $actual, $ready));
                if ($mode !== 'heating' || $pump !== 1.0 || !isset($target,$actual)) {
                    unset($targets[$no]);
                    continue;
                }
                if (($targets[$no][0] ?? null) !== $target) {
                    $targets[$no] = [$target,$t];
                }
                if ($ready && $actual - $target >= 5) {
                    $this->hit("hk:$no:over", 60, 1, "Heizkreis $no bleibt über Soll",
                        "Zuletzt $actual °C statt $target °C. Mindestens 5 K Abweichung für 60 Heizminuten nach 15 Minuten Anlauf.");
                }
            }
            if ($stable && isset($flow,$v['return']) && $v['return'] - $flow >= 2) {
                $this->hit('reverse', 15, 1, 'WP-Rücklauf wärmer als Vorlauf',
                    "Zuletzt {$v['return']} °C gegenüber $flow °C. Mindestens 2 K über 15 Minuten.");
            }
            if ($stable && $v['modulation'] > 0 && $power > 0 && $heat !== null && $heat <= 0) {
                $this->hit('heat', 20, 1, 'Verdichter läuft ohne Wärmeabgabe', "Zuletzt $heat kW Wärme bei $power kW Stromaufnahme. Mindestens 20 Minuten im Heizbetrieb.");
            }
            if ($v['modulation'] > 0 && $power === 0.0 && $heat > 0) {
                $this->hit('zero', 15, 1, 'Strommessung zeigt null', "Mindestens 15 Minuten bei laufendem Verdichter mit Wärmeabgabe, zuletzt $heat kW bei 0 kW Stromaufnahme.");
            }
            if ($mode === 'water' && isset($v['dhw_top'])) {
                $water[$t] = $v['dhw_top'];
                if (isset($water[$t - 3600])) {
                    $rise = round($v['dhw_top'] - $water[$t - 3600], 2);
                    if ($rise < 1) {
                        $this->hit('water', 1, 1, 'Warmwasserspeicher erwärmt sich kaum',
                            "Oben $rise K Änderung in 60 Minuten, unter 1 K. Gleichzeitige Entnahme ist möglich.", $t - 3600);
                    }
                    unset($water[$t - 3600]);
                }
            } else {
                $water = [];
            }
            $running = $v['modulation'] === null ? null : $v['modulation'] > 0;
            if ($running === null || $mode === 'defrost') {
                $run = null;
            } elseif ($running && ($previous['running'] ?? null) === false && $previous['mode'] !== 'defrost') {
                $run = $t;
            } elseif (!$running && $run !== null) {
                if ($t - $run < 600) {
                    $short[$run] = true;
                }
                $run = null;
            }
            if ($mode === 'defrost') {
                $iceMinutes[$t] = true;
                if (isset($previous['state']) && $previous['state'] !== 10.0) {
                    $ice[$t] = true;
                }
            }
            unset($short[$t - 7200], $ice[$t - 7200], $iceMinutes[$t - 7200]);
            if (count($short) >= 4) {
                $this->hit('cycles', 1, 1, 'Häufige kurze Verdichterläufe',
                    count($short) . ' abgeschlossene Läufe unter zehn Minuten in zwei Stunden.', array_key_first($short));
            }
            if (count($ice) >= 3) {
                $this->hit('ice', 1, 2, 'Abtauvorgänge häufen sich', count($ice) . ' Starts in zwei Stunden, '
                    . count($iceMinutes) . ' Minuten Abtauung. Außen zuletzt ' . ($outside === null ? 'unbekannt' : "$outside °C") . '.', array_key_first($ice));
            }
            foreach ($this->open as $id => $entry) {
                if ($entry[5] <= $t) {
                    $this->finish($id);
                }
            }
            $previous = $v + compact('running','mode');
        }
        foreach (array_keys($this->open) as $id) {
            $this->finish($id);
        }
        foreach ($deficits as $no => $tracker) {
            $this->deficit((int) $no, $tracker->finish());
        }
        if ($this->last !== null) {
            $this->compareDays($day, $this->last + 60);
        }
        $this->order();
        return ['events'=>$this->events,'counts'=>$this->counts,'last'=>$this->last,
            'missing'=>array_keys(array_diff_key($expected, $this->seen)),
            'usable'=>(bool) $this->seen];
    }

    private function channel(string $name, ?float $value): void {
        if ($value !== null) {
            $this->seen[$name] = true;
        } elseif (isset($this->seen[$name])) {
            $this->hit('invalid:' . $name, 1, 2, $name . ' ohne gültige Werte',
                'Zuvor aktiver Messkanal ohne gültigen Wert. Ab 60 Minuten als Warnung eingestuft.');
        }
    }
}
