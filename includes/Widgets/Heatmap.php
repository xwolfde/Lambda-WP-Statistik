<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;
use Xwolf\Lambda\TemperatureMap;

final class Heatmap extends Widget {
    protected const INFO = 'Jede Spalte steht für eine Stunde in deiner Profilzeit. Die Farbe zeigt den Mittelwert der gültigen Messzeiten. Die feste Skala verläuft von Dunkelblau unter −20 °C bis Dunkelrot über 40 °C. Gleiche Werte haben in allen Zeiträumen dieselbe Farbe. Bei der Winterzeitumstellung zählen beide gleichlautenden Stunden gemeinsam. Fehlende Messzeiten werden nicht aufgefüllt. Die Stundenangaben beziehen sich auf den Beginn der Messintervalle.';
    protected const TEMPLATE = 'heatmap';

    public static function shade(float $value): int {
        return match (true) {
            $value < -20=>0,
            $value > 40=>62,
            default=>21 + (int) round($value),
        };
    }

    public static function prepare(\Xwolf\Lambda\Accounts $a, int $actor, \Xwolf\Lambda\Config $config,
        \Xwolf\Lambda\ProfileTime $profileTime, array $overview, array $view, array $input, array &$widgetData): array {
        $heatmap = null;
        $heatAvailable = [];
        $sensor = $input['sensor'] ?? ($view['slug'] === 'storage' ? 'buffer_top' : 'ambient');
        $explicit = isset($input['sensor']) && is_string($sensor) && isset(TemperatureMap::SENSORS[$sensor]);
        if (isset($input['sensor']) && !$explicit) {
            $sensor = 'ambient';
        }
        $window = $widgetData['heatmap'] ?? $overview;
        if (isset($view['layout']['heatmap']) && !isset($window['problem'])) {
            $map = new TemperatureMap($a, $actor, $profileTime->zone);
            $heatAvailable = $map->available($window);
            if (!isset($heatAvailable[$sensor]) && $heatAvailable && !$explicit) {
                $sensor = array_key_first($heatAvailable);
            }
            $heatmap = isset($heatAvailable[$sensor]) ? $map->read($window, $sensor) : [];
        }
        return compact('sensor','heatmap','heatAvailable');
    }
}
