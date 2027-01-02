<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Duration-weighted temperatures by local date and hour of day. */
final class TemperatureMap {
    public const SENSORS = [
        'ambient'=>'Außentemperatur', 'flow'=>'Wärmepumpe · Vorlauf', 'return'=>'Wärmepumpe · Rücklauf',
        'circuit_flow'=>'Heizkreis 1 · Vorlauf', 'circuit_target'=>'Heizkreis 1 · Sollvorlauf',
        'buffer_top'=>'Puffer · oben', 'buffer_bottom'=>'Puffer · unten',
        'dhw_top'=>'Warmwasser · oben', 'dhw_bottom'=>'Warmwasser · unten',
    ];

    public function __construct(private Accounts $store, private int $actor, private DateTimeZone $zone) {
    }

    /** A zero temperature is valid whenever its measured duration is positive. */
    public function available(array $window): array {
        $device = $window['device'];
        $fields = [];
        foreach (self::SENSORS as $name => $label) {
            $fields[] = "MAX(h.{$name}_s) AS `$name`";
        }
        $row = $this->store->query('SELECT ' . implode(',', $fields) . '
            FROM hourly_metrics h JOIN tenant_memberships m ON m.tenant_id=h.tenant_id
            WHERE m.user_id=? AND m.active AND h.tenant_id=? AND h.device_id=? AND h.series_id=?
            AND h.calc_version=? AND h.hour_utc>=? AND h.hour_utc<?',
            $this->actor, $device['tenant_id'], $device['device_id'], $device['id'], HourlyMetrics::VERSION,
            gmdate('Y-m-d H:i:s', $window['start']), gmdate('Y-m-d H:i:s', $window['end']))->fetch(\PDO::FETCH_ASSOC);
        return array_intersect_key(self::SENSORS, array_filter($row));
    }

    public function read(array $window, string $sensor): array {
        Accounts::check(isset(self::SENSORS[$sensor]));
        $device = $window['device'];
        $rows = $this->store->query("SELECT h.hour_utc,h.{$sensor}_sum_x100s AS total,h.{$sensor}_s AS seconds
            FROM hourly_metrics h JOIN tenant_memberships m ON m.tenant_id=h.tenant_id
            WHERE m.user_id=? AND m.active AND h.tenant_id=? AND h.device_id=? AND h.series_id=?
            AND h.calc_version=? AND h.hour_utc>=? AND h.hour_utc<? AND h.{$sensor}_s>0",
            $this->actor, $device['tenant_id'], $device['device_id'], $device['id'], HourlyMetrics::VERSION,
            gmdate('Y-m-d H:i:s', $window['start']), gmdate('Y-m-d H:i:s', $window['end']));
        return self::matrix($rows, $window['start'], $window['end'], $this->zone);
    }

    public static function matrix(iterable $rows, int $start, int $end, DateTimeZone $zone): array {
        $utc = new DateTimeZone('UTC');
        $first = (new DateTimeImmutable('@' . $start))->setTimezone($zone)->setTime(0, 0);
        $last = (new DateTimeImmutable('@' . ($end - 1)))->setTimezone($zone)->setTime(0, 0);
        $days = $first->diff($last)->days + 1;
        $step = $days <= 63 ? 1 : 7 * (int) ceil($days / 441);
        $labels = $cells = $values = [];
        for ($offset = 0; $offset < $days; $offset += $step) {
            $from = $first->modify("+$offset days");
            $until = min($last, $from->modify('+' . ($step - 1) . ' days'));
            $labels[] = $from->format('d.m.Y') . ($from < $until ? ' – ' . $until->format('d.m.Y') : '');
        }
        foreach ($rows as $row) {
            if (!$row['seconds']) {
                continue;
            }
            $time = (new DateTimeImmutable($row['hour_utc'], $utc))->setTimezone($zone);
            $index = intdiv($first->diff($time->setTime(0, 0))->days, $step);
            $hour = (int) $time->format('G');
            $cells[$index][$hour] ??= ['total'=>0, 'seconds'=>0];
            $cells[$index][$hour]['total'] += (int) $row['total'];
            $cells[$index][$hour]['seconds'] += (int) $row['seconds'];
        }
        foreach ($cells as $index => $hours) {
            foreach ($hours as $hour => $cell) {
                $value = $cell['total'] / (100 * $cell['seconds']);
                $cells[$index][$hour]['value'] = $value;
                $values[] = $value;
            }
        }
        if (!$values) {
            return [];
        }
        $low = min($values);
        $high = max($values);
        return compact('labels','cells','low','high','step');
    }
}
