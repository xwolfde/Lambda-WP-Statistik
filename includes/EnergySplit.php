<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Separate the WP meter allocation from the independent component model. */
final class EnergySplit {
    public const MODES = [
        'heating'=>'Heizkreis / Pufferladung', 'water'=>'Warmwasserladung',
        'defrost'=>'Abtauen', 'cooling'=>'Kühlen', 'idle'=>'Bereitschaft / Nachlauf',
        'unknown'=>'Nicht zuordenbar',
    ];
    // Signal, component name, highest valid value (binary switch or percentage).
    public const PARTS = [
        'compressor'=>['heatpump.11','Verdichter',100],
        'source'=>['heatpump.12','Energiequellenmotor',100],
        'primary'=>['heatpump.13','Heizungsladepumpe',100],
        'circuit'=>['circuit.3','Heizkreispumpe',1],
        'buffer'=>['buffer.3','Pufferladepumpe',1],
        'water'=>['boiler.3','Warmwasser-Ladeausgang',1],
        'circulation'=>['boiler.5','Zirkulationspumpe',1],
        'fresh'=>['boiler.7','Frischwasserpumpe',100],
        'auxiliary'=>['heatpump.24','Externer Wärmeerzeuger',1],
    ];

    public array $modes = [];
    public array $byRate = [];
    public array $minutes = [];
    public array $valid = [];
    public int $meterMinutes = 0;
    private array $signals = [];
    private array $parts = [];

    public static function labels(array $columns = []): array {
        $labels = [];
        foreach (self::PARTS as $part => [$signal, $label]) {
            $labels['watts_' . $part . '_1'] = $label . ' 1';
            foreach ($columns as $column) {
                if ($column['key'] === $signal) {
                    $no = (int) $column['no'];
                    $labels["watts_{$part}_$no"] = "$label $no";
                }
            }
        }
        return $labels;
    }

    public function header(array $columns): void {
        $map = HourlyMetrics::positions($columns);
        $this->signals = ['meter'=>$map['electric'], 'state'=>$map['state']];
        $this->parts = [];
        $keys = array_flip(array_column(self::PARTS, 0));
        $names = array_keys(self::PARTS);
        foreach ($columns as $index => $column) {
            if (isset($keys[$column['key']])) {
                $part = $names[$keys[$column['key']]];
                $id = 'watts_' . $part . '_' . (int) $column['no'];
                $this->parts[$id] = [$index + 1, self::PARTS[$part][2], $part];
                $this->minutes[$id] ??= 0;
                $this->valid[$id] ??= 0;
            }
        }
    }

    public function add(array $fields, ?array $tariff = null): string {
        if ($tariff !== null) {
            [$date, $night] = $tariff;
            $this->byRate[$date][$night ? 'night' : 'day'] ??= [];
            $band = &$this->byRate[$date][$night ? 'night' : 'day'];
        }
        $active = [];
        foreach ($this->parts as $id => [$index, $max, $part]) {
            $value = (float) $fields[$index];
            if ($value < 0 || $value > $max || ($max === 1 && $value !== 0.0 && $value !== 1.0)) {
                continue;
            }
            $this->valid[$id]++;
            $active[$part] ??= false;
            if ($value > 0) {
                $this->minutes[$id]++;
                $active[$part] = true;
            }
            if ($tariff !== null) {
                $band['minutes'][$id] = ($band['minutes'][$id] ?? 0) + (int) ($value > 0);
            }
        }
        $state = $this->signals['state'] === null ? null : (float) $fields[$this->signals['state']];
        $water = $active['water'] ?? null;
        $buffer = $active['buffer'] ?? null;
        $mode = match (true) {
            $state === 10.0=>'defrost',
            $state === 9.0=>'cooling',
            in_array($state, [2.0,3.0,20.0], true) && ($active['compressor'] ?? null) === false=>'idle',
            !in_array($state, [5.0,6.0,7.0], true)=>'unknown',
            $water && !$buffer=>'water',
            $water === false && ($buffer || !empty($active['circuit']))=>'heating',
            default=>'unknown',
        };
        if ($this->signals['meter'] === null) {
            return $mode;
        }
        $power = (float) $fields[$this->signals['meter']];
        if ($power < 0 || $power > 1000000) {
            return $mode;
        }
        $this->meterMinutes++;
        $ws = (int) round($power * 60000);
        $this->modes[$mode] = ($this->modes[$mode] ?? 0) + $ws;
        if ($tariff !== null) {
            $band['modes'][$mode] = ($band['modes'][$mode] ?? 0) + $ws;
        }
        return $mode;
    }
}
