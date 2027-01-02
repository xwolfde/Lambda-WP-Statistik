<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** One sample represents [timestamp, timestamp + 60 s). Process in ascending UTC order. */
final class HourlyMetrics {
    public const VERSION = 1;
    public const GAP = 1;
    public const INVALID = 2;
    public const CONFLICT = 4;
    public const UNCERTAIN = 8;
    public const BOUNDARY = 16;
    public const UNKNOWN_START = 32;

    private const SIGNALS = [
        'ambient'=>'ambient.0', 'flow'=>'heatpump.0', 'return'=>'heatpump.1',
        'circuit_flow'=>'circuit.0', 'circuit_target'=>'circuit.2',
        'dhw_top'=>'boiler.0', 'dhw_bottom'=>'boiler.1',
        'buffer_top'=>'buffer.0', 'buffer_bottom'=>'buffer.1',
        'cop'=>'heatpump.16', 'modulation'=>'heatpump.11',
        'heat'=>'heatpump.17', 'electric'=>'emanager.1', 'state'=>'heatpump.21',
        'level'=>'heatpump.19', 'number'=>'heatpump.20', 'charge'=>'boiler.3',
    ];
    private const RUNS = [
        'compressor'=>['compressor_valid_s','compressor_on_s'],
        'defrost'=>['state_valid_s','defrost_s'],
        'dhw'=>['dhw_valid_s','dhw_charge_s'],
        'alarm'=>['alarm_valid_s','alarm_s'],
    ];
    private const LEVELS = [1=>'message', 2=>'warning', 3=>'alarm', 4=>'fault'];
    private const TEMPERATURES = ['ambient','flow','return','circuit_flow','circuit_target',
        'dhw_top','dhw_bottom','buffer_top','buffer_bottom'];

    private array $hour = [];
    private array $previous = [];
    private array $active = [];
    private ?int $last = null;
    public array $hours = [];
    public array $events = [];

    /** Use the catalogued module numbers. Do not assign a shared meter to multiple pumps. */
    public static function positions(array $columns): array {
        $positions = $pumps = [];
        foreach ($columns as $i => $column) {
            $no = (int) $column['no'];
            $positions[$column['key'] . ':' . $no] = $i + 1;
            if ($column['family'] === 'heatpump') {
                $pumps[$no] = true;
            }
        }
        $map = [];
        foreach (self::SIGNALS as $name => $key) {
            $map[$name] = $positions[$key . ($name === 'electric' ? ':2' : ':1')] ?? null;
        }
        if (count($pumps) > 1) {
            $map['electric'] = null;
        }
        return $map;
    }

    private function begin(int $time): void {
        $this->hour = ['hour_utc'=>gmdate('Y-m-d H:00:00', $time), 'calc_version'=>self::VERSION,
            'quality_flags'=>self::BOUNDARY, 'observed_s'=>0, 'heat_s'=>0, 'electric_s'=>0, 'paired_s'=>0,
            'heat_positive_ws'=>0, 'heat_negative_ws'=>0, 'electric_ws'=>0, 'paired_heat_ws'=>0, 'paired_electric_ws'=>0];
        foreach (self::RUNS as $type => [$valid, $on]) {
            $this->hour += [$valid=>0, $on=>0, $type . '_starts'=>0];
        }
        foreach (array_merge(self::TEMPERATURES, ['spread','circuit_error','cop','modulation']) as $field) {
            $this->hour += [$field . '_s'=>0, $field . '_sum_x100s'=>0,
                $field . '_min_x100'=>null, $field . '_max_x100'=>null];
        }
    }

    private function closeHour(): void {
        if ($this->hour) {
            if ($this->hour['observed_s'] < 3600) {
                $this->hour['quality_flags'] |= self::GAP;
            }
            $this->hours[] = $this->hour;
            $this->hour = [];
        }
    }

    private function measure(string $key, float $value): void {
        $x = (int) round($value * 100);
        $h = &$this->hour;
        $h[$key . '_s'] += 60;
        $h[$key . '_sum_x100s'] += $x * 60;
        $h[$key . '_min_x100'] = min($h[$key . '_min_x100'] ?? $x, $x);
        $h[$key . '_max_x100'] = max($h[$key . '_max_x100'] ?? $x, $x);
    }

    private function energy(?float $heat, ?float $electric): void {
        $h = &$this->hour;
        if ($heat !== null) {
            $q = (int) round($heat * 60000);
            $h['heat_s'] += 60;
            $h['heat_positive_ws'] += max(0, $q);
            $h['heat_negative_ws'] += min(0, $q);
        }
        if ($electric !== null) {
            $e = (int) round($electric * 60000);
            $h['electric_s'] += 60;
            $h['electric_ws'] += $e;
        }
        if ($heat !== null && $electric !== null) {
            $h['paired_s'] += 60;
            $h['paired_heat_ws'] += $q;
            $h['paired_electric_ws'] += $e;
        }
    }

    private function closeEvent(string $type, ?int $end, int $flags): void {
        $event = $this->active[$type];
        $event['end_utc'] = $end === null ? null : gmdate('Y-m-d H:i:s', $end);
        $event['quality_flags'] |= $flags;
        $this->events[] = $event;
        unset($this->active[$type]);
    }

    /** null means unknown, zero means confirmed inactive. */
    private function signal(string $type, ?int $code, int $time, int $flags): void {
        $previous = $this->previous[$type] ?? null;
        $this->previous[$type] = $code;
        if ($code !== null && isset(self::RUNS[$type])) {
            [$valid, $on] = self::RUNS[$type];
            $this->hour[$valid] += 60;
            if ($code) {
                $this->hour[$on] += 60;
                if ($previous === 0) {
                    $this->hour[$type . '_starts']++;
                }
            }
        }
        if ($previous && $previous !== $code) {
            $this->closeEvent($type, $time, $code === null ? self::INVALID : 0);
        }
        if ($code) {
            if ($previous !== $code) {
                if ($previous === null) {
                    $flags |= self::UNKNOWN_START;
                    $this->hour['quality_flags'] |= self::UNKNOWN_START;
                }
                $this->active[$type] = ['start_utc'=>gmdate('Y-m-d H:i:s', $time), 'event_type'=>$type,
                    'event_code'=>$code, 'calc_version'=>self::VERSION, 'quality_flags'=>$flags];
            }
            $this->active[$type]['quality_flags'] |= $flags;
        }
    }

    public function add(int $time, array $fields, array $positions, int $flags = 0): void {
        Accounts::check($this->last === null || $time > $this->last, 'Überlappende Zeitbereiche im Archivindex.');
        if ($this->last !== null && intdiv($time, 3600) !== intdiv($this->last, 3600)) {
            $this->closeHour();
        }
        if (!$this->hour) {
            $this->begin($time);
        }
        if ($this->last !== null && $time !== $this->last + 60) {
            foreach (array_keys($this->active) as $type) {
                $this->closeEvent($type, $this->last + 60, self::GAP);
            }
            $this->previous = [];
        }
        $this->last = $time;
        $this->hour['quality_flags'] |= $flags;
        if ($flags & self::CONFLICT) {
            foreach (array_keys($this->active) as $type) {
                $this->closeEvent($type, $time, self::CONFLICT);
            }
            $this->previous = [];
            return;
        }
        $this->hour['observed_s'] += 60;
        $v = [];
        foreach ($positions as $name => $index) {
            $value = $index !== null && isset($fields[$index]) ? (float) $fields[$index] : null;
            if ($value !== null && (!is_finite($value) || $value === -300.0 || $value === -327.68 || abs($value) > 1000000)) {
                $value = null;
            }
            $v[$name] = $value;
        }
        foreach (self::TEMPERATURES as $key) {
            if ($v[$key] !== null && $v[$key] >= -100 && $v[$key] <= 200) {
                $this->measure($key, $v[$key]);
            } else {
                $v[$key] = null;
            }
        }
        if (isset($v['flow'], $v['return'])) {
            $this->measure('spread', $v['flow'] - $v['return']);
        }
        // No confirmed demand signal in the trendlog. Leave circuit_error unobserved.
        if ($v['electric'] < 0) {
            $v['electric'] = null;
        }
        $this->energy($v['heat'], $v['electric']);
        $mod = $v['modulation'];
        if ($mod < 0 || $mod > 100) {
            $v['modulation'] = $mod = null;
        }
        if ($mod > 0) {
            $this->measure('modulation', $mod);
            if ($v['electric'] > 0) {
                if ($v['cop'] > 0 && $v['cop'] <= 20) {
                    $this->measure('cop', $v['cop']);
                } else {
                    $this->hour['quality_flags'] |= self::INVALID;
                }
            }
        }
        foreach (['state'=>[0,1,2,3,4,5,6,7,9,10,20,30,31,40], 'charge'=>[0,1], 'level'=>[0,1,2,3,4]] as $key => $allowed) {
            if ($v[$key] === null || (float) (int) $v[$key] !== $v[$key] || !in_array((int) $v[$key], $allowed, true)) {
                $v[$key] = null;
            }
        }
        if ($v['number'] < 0 || $v['number'] > 65535 || (float) (int) $v['number'] !== $v['number']) {
            $v['number'] = null;
        }
        if (in_array(null, $v, true)) {
            $this->hour['quality_flags'] |= self::INVALID;
        }
        $this->signal('compressor', $mod === null ? null : (int) ($mod > 0), $time, $flags);
        $this->signal('defrost', $v['state'] === null ? null : ($v['state'] == 10 ? 10 : 0), $time, $flags);
        $this->signal('dhw', $v['charge'] === null ? null : (int) $v['charge'], $time, $flags);
        foreach (self::LEVELS as $level => $type) {
            $this->signal($type, $v['level'] === null ? null : ($v['level'] == $level ? $level : 0), $time, $flags);
        }
        $this->signal('error_number', $v['number'] === null ? null : (int) $v['number'], $time, $flags);
    }

    /** Retain only the prior minute's transition state, never store its partial hour. */
    public function prime(int $stamp, array $fields, array $positions, int $flags): void {
        $this->add($stamp, $fields, $positions, $flags);
        Accounts::check(!$this->active, 'Offene Phase am Beginn des Rechenfensters.');
        $this->hour = [];
    }

    public function finish(bool $hasLater = false): void {
        $this->closeHour();
        foreach (array_keys($this->active) as $type) {
            $this->closeEvent($type, $hasLater ? $this->last + 60 : null, $hasLater ? self::GAP : 0);
        }
    }
}
