<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;
use DomainException;
use Xwolf\Lambda\{TrendImports, TemperatureMap, TemperatureSeries};

final class Temperatures extends Widget {
    protected const INFO = 'Unter „Temperaturen auswählen“ kannst du mehrere Messreihen für Diagramm und Tabelle kombinieren. Die Standardauswahl zeigt Außenluft und WP-Vor- und Rücklauf. Sollvorlauf ist der vom Regler angestrebte Wert. Jeder Mittelwert berücksichtigt nur die gültigen Messzeiten des jeweiligen Sensors. Bei Lücken fehlen Linien oder es erscheinen einzelne Punkte.';
    protected const TEMPLATE = 'temperatures';

    public static function points(\Xwolf\Lambda\Accounts $store, int $actor, \Xwolf\Lambda\ProfileTime $clock,
        array $device, int $start, int $end): array {
        $hours = intdiv($end - $start, 3600);
        $step = $hours <= 720 ? 1 : 24 * (int) ceil($hours / (24 * 720));
        $date = gmdate('Y-m-d H:i:s', $start);
        $columns = [];
        foreach (TemperatureMap::SENSORS as $field => $label) {
            $columns[] = "SUM(h.{$field}_sum_x100s)/NULLIF(100.0*SUM(h.{$field}_s),0) AS `$field`";
            $columns[] = "SUM(h.{$field}_s) AS {$field}_s";
        }
        $rows = $store->query("SELECT TIMESTAMPDIFF(HOUR,?,h.hour_utc) DIV ? AS bucket,"
            . implode(',', $columns) . "
            FROM hourly_metrics h JOIN tenant_memberships m ON m.tenant_id=h.tenant_id
            WHERE m.user_id=? AND m.active AND h.tenant_id=? AND h.device_id=? AND h.series_id=?
            AND h.calc_version=? AND h.hour_utc>=? AND h.hour_utc<? GROUP BY bucket",
            $date, $step, $actor, $device['tenant_id'], $device['device_id'], $device['id'],
            \Xwolf\Lambda\HourlyMetrics::VERSION, $date, gmdate('Y-m-d H:i:s', $end));
        $values = [];
        foreach ($rows as $row) {
            $values[$row['bucket']] = $row;
        }
        $points = [];
        for ($i = 0, $t = $start; $t < $end; $i++, $t += $step * 3600) {
            $points[] = ['time'=>$clock->format($t), 'seconds'=>min($end - $t, $step * 3600)] + ($values[$i] ?? []);
        }
        return compact('step','points');
    }

    public static function prepare(\Xwolf\Lambda\Accounts $a, int $actor, \Xwolf\Lambda\Config $config,
        \Xwolf\Lambda\ProfileTime $profileTime, array $overview, array $view, array $input, array &$widgetData): array {
        $curveOptions = TemperatureSeries::options($a, $actor, $overview['device']);
        $preset = array_column($view['oszi'] ?? [], 'key');
        if (!isset($view['oszi'])) {
            $preset = match ($view['slug']) {
                'storage'=>['buffer_top','buffer_bottom','buffer_2_1'],
                'water'=>['dhw_top','dhw_bottom','boiler_2_1'],
                'heating'=>['ambient','circuit_flow','circuit_target'],
                default=>[],
            };
        }
        $curves = TemperatureSeries::selected($curveOptions, $input['curves'] ?? $preset);
        $extra = array_diff_key($curveOptions, TemperatureMap::SENSORS);
        $window = $widgetData['temperatures'] ?? $overview;
        $extraValues = [];
        $archiveMissing = false;
        if ($extra && isset($view['layout']['temperatures']) && !empty($window['temperatures'])) {
            try {
                $extraValues = (new TrendImports($a, $actor, $config))->extraTemperatures($window, $extra, $curves);
            } catch (DomainException $failure) {
                $archiveMissing = true;
            }
        }
        return compact('curveOptions','curves','extraValues','archiveMissing');
    }
}
