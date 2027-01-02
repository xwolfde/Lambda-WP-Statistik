<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DomainException;
use Xwolf\Lambda\{TrendImports, Widget};

/** One archive pass per distinct filter window, even when several cards are visible. */
abstract class Diagnostics extends Widget {
    protected const TEMPLATE = 'diagnostics';
    protected const UNIT = 'min';
    protected const GROUP = 'Gruppe';
    protected const COUNT = 'Phasen';
    public const TYPES = [
        'sourceDelta'=>SourceDelta::class, 'lift'=>Lift::class, 'hotGas'=>HotGas::class,
        'defrostClimate'=>DefrostClimate::class, 'cycleLengths'=>CycleLengths::class,
    ];

    public array $rows = [];

    public static function prepare(TrendImports $imports, array $overview, array $layout, array $widgetData): array {
        $windows = $diagnostics = $diagnosticHints = [];
        foreach (array_intersect_key(self::TYPES, $layout) as $key => $class) {
            $window = $widgetData[$key] ?? $overview;
            if (!isset($window['problem'])) {
                $slot = $window['start'] . ':' . $window['end'];
                $windows[$slot][$key] = new $class();
            }
        }
        foreach ($windows as $slot => $cards) {
            [$start, $end] = array_map('intval', explode(':', $slot));
            try {
                $samples = $imports->samples($overview['device'], $start - 60, $end + 60);
                self::collect($samples, $start, $end, $cards);
                foreach ($cards as $key => $card) {
                    ksort($card->rows);
                    $diagnostics[$key] = $card->rows;
                    $diagnosticHints[$key] = $card->emptyHint();
                }
            } catch (DomainException $failure) {
                continue;
            }
        }
        return compact('diagnostics','diagnosticHints');
    }

    public static function collect(iterable $samples, int $start, int $end, array $cards): void {
        $positions = [];
        $last = null;
        foreach ($samples as [$stamp,$fields,$header]) {
            if ($header !== null) {
                $positions = [];
                foreach ($header as $i => $column) {
                    if ((int) $column['no'] === 1) {
                        $positions[$column['key']] = $i + 1;
                    }
                }
            }
            $values = [];
            foreach (['heatpump.2','heatpump.3','heatpump.4','heatpump.5','heatpump.8','ambient.0',
                'heatpump.11','heatpump.21'] as $name) {
                $raw = $fields[$positions[$name] ?? -1] ?? null;
                $number = is_numeric($raw) ? (float) $raw : null;
                $values[$name] = $number >= -100 && $number <= 200 ? $number : null;
            }
            $load = $values['heatpump.11'];
            $values['heatpump.11'] = $load >= 0 && $load <= 100 ? $load : null;
            foreach ($cards as $card) {
                $card->sample($values, $last === $stamp - 60, $stamp >= $start && $stamp < $end);
            }
            $last = $stamp;
        }
    }

    public function emptyHint(): string {
        return 'Keine auswertbaren Messwerte oder vollständigen Phasen im Zeitraum.';
    }

    abstract protected function sample(array $values, bool $adjacent, bool $inside): void;

    protected function record(int $index, string $label, float $value): void {
        $this->rows[$index] ??= ['label'=>$label,'count'=>0,'sum'=>0.0,'min'=>$value,'max'=>$value];
        $row = &$this->rows[$index];
        $row['count']++;
        $row['sum'] += $value;
        $row['min'] = min($row['min'], $value);
        $row['max'] = max($row['max'], $value);
    }
}
