<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Xwolf\Lambda\{ElectricityTariff, EnergySplit, HourlyMetrics, TrendImports, Widget};

abstract class Report extends Widget {
    protected const TEMPLATE = 'report';
    protected const MODES = ['total'=>'Wärmepumpe gesamt'] + EnergySplit::MODES;
    protected const MONTHS = ['Jan','Feb','Mär','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];
    protected const EMPTY = ['electric'=>0,'heat'=>0,'paired'=>0,'input'=>0,'run'=>0,'starts'=>0,
        'powerTime'=>0,'heatTime'=>0,'pairTime'=>0,'valid'=>0,'transitions'=>0,'minutes'=>0,'cost'=>0.0,'unpriced'=>0];

    public static function prepare(TrendImports $imports, array $overview, array $layout, DateTimeZone $zone,
        ?ElectricityTariff $tariff, array $ranges): array {
        if (!array_intersect_key($layout, array_flip(['annual','monthly','comparison']))) {
            return [];
        }
        if ($overview['period'] === 'year' && empty($overview['year'])) {
            return ['reportError'=>'Bitte ein verfügbares Kalenderjahr wählen.'];
        }
        $device = $overview['device'];
        $default = $overview['period'] === 'year' ? $overview['year'] : $overview['years'][0];
        $reportYears = [];
        foreach (['monthly','annual'] as $name) {
            if (isset($layout[$name])) {
                $reportYears[$name] = isset($ranges[$name]) ? (int) substr($ranges[$name], 5) : $default;
            }
        }
        $end = strtotime($device['last_hour'] . ' UTC') + 3600;
        $first = strtotime($device['first_hour'] . ' UTC');
        if (!isset($layout['comparison'])) {
            $begin = new DateTimeImmutable(min($reportYears) . '-01-01', $zone);
            $after = new DateTimeImmutable((max($reportYears) + 1) . '-01-01', $zone);
            $first = max($first, $begin->getTimestamp() - 60);
            $end = min($end, $after->getTimestamp());
        }
        try {
            $days = self::aggregate($imports->samples($device, $first, $end), $zone, $tariff);
        } catch (DomainException $failure) {
            return ['reportError'=>'Das Minutenarchiv ist nicht verfügbar.'];
        }
        return compact('days','reportYears','default');
    }

    protected function canExport(array $yearTotal): bool {
        return (bool) $yearTotal;
    }

    protected function calendar(array $days, int|string $reportYear): array {
        $months = array_fill(1, 12, []);
        $yearTotal = [];
        foreach ($days as $date => $values) {
            if (substr($date, 0, 4) === (string) $reportYear) {
                self::merge($months[(int) substr($date, 5, 2)], $values);
                self::merge($yearTotal, $values);
            }
        }
        return [$months, $yearTotal];
    }

    protected static function merge(array &$group, array $values): void {
        foreach ($values as $mode => $row) {
            $group[$mode] ??= self::EMPTY;
            foreach ($row as $field => $value) {
                $group[$mode][$field] = ($group[$mode][$field] ?? 0) + $value;
            }
        }
    }

    /** Sum exact watt-seconds and paired samples before division. Preserve transitions across midnight. */
    public static function aggregate(iterable $samples, DateTimeZone $zone, ?ElectricityTariff $tariff, ?int $start = null, bool $heatingBands = false, bool $daily = false): array {
        $days = [];
        $previous = $last = null;
        $split = new EnergySplit();
        $nextDay = 0;
        foreach ($samples as [$stamp, $fields, $header]) {
            if ($header !== null) {
                $split->header($header);
                $map = HourlyMetrics::positions($header);
            }
            if ($start !== null && $stamp < $start) {
                $mod = self::sample($fields, $map['modulation']);
                $previous = $mod === null || $mod < 0 || $mod > 100 ? null : $mod > 0;
                $last = $stamp;
                continue;
            }
            if ($stamp >= $nextDay) {
                $local = (new DateTimeImmutable('@' . $stamp))->setTimezone($zone);
                $date = $local->format('Y-m-d');
                $nextDay = $local->modify('tomorrow')->getTimestamp();
                if ($tariff && isset($priorDate)) {
                    self::bill($days[$priorDate], $tariff, $split);
                }
                $priorDate = $date;
                $split->byRate = [];
            }
            $mode = $split->add($fields, $tariff?->at($stamp));
            $power = self::sample($fields, $map['electric']);
            $heat = self::sample($fields, $map['heat']);
            $mod = self::sample($fields, $map['modulation']);
            $running = $mod === null || $mod < 0 || $mod > 100 ? null : $mod > 0;
            $known = $last === $stamp - 60 && $previous !== null && $running !== null;
            if ($daily) {
                $ambient = self::sample($fields, $map['ambient']);
                if ($ambient !== null && $ambient >= -100 && $ambient <= 200) {
                    $days[$date]['total'] ??= self::EMPTY;
                    $days[$date]['total']['ambientSum'] = ($days[$date]['total']['ambientSum'] ?? 0) + $ambient;
                    $days[$date]['total']['ambientCount'] = ($days[$date]['total']['ambientCount'] ?? 0) + 1;
                }
            }
            $groups = ['total', $mode];
            if ($heatingBands && $mode === 'heating') {
                $outside = self::sample($fields, $map['ambient']);
                if ($outside !== null && $outside >= -100 && $outside <= 200) {
                    $groups[] = match (true) {
                        $outside < 0 => 'ratioFrost',
                        $outside < 10 => 'ratioMild',
                        default => 'ratioWarm',
                    };
                }
            }
            foreach ($groups as $key) {
                $days[$date][$key] ??= self::EMPTY;
                $row = &$days[$date][$key];
                $row['minutes']++;
                if ($heat !== null) {
                    $row['heat'] += (int) round($heat * 60000);
                    $row['heatTime']++;
                }
                if ($power !== null && $power >= 0) {
                    $row['electric'] += (int) round($power * 60000);
                    $row['powerTime']++;
                    if ($heat !== null) {
                        $row['pairTime']++;
                        $row['input'] += (int) round($power * 60000);
                        $row['paired'] += (int) round($heat * 60000);
                    }
                }
                $row['valid'] += (int) ($running !== null);
                $row['run'] += (int) $running;
                $row['transitions'] += (int) $known;
                $row['starts'] += (int) ($known && !$previous && $running);
                unset($row);
            }
            $last = $stamp;
            $previous = $running;
        }
        if ($tariff && isset($priorDate)) {
            self::bill($days[$priorDate], $tariff, $split);
        }
        return $days;
    }

    private static function bill(array &$day, ElectricityTariff $tariff, EnergySplit $split): void {
        $bill = $tariff->costs($split, false, []);
        $day['total']['cost'] = $bill['euros'];
        $day['total']['unpriced'] = (int) (!$bill['covered'] || $bill['missing'] > 0);
    }

    private static function sample(array $fields, ?int $index): ?float {
        if ($index === null || !is_numeric($fields[$index] ?? null)) {
            return null;
        }
        $value = (float) $fields[$index];
        return abs($value) > 1000000 || in_array($value, [-300.0,-327.68], true) ? null : $value;
    }

    protected function visibleModes(array $totals): array {
        $modes = [];
        foreach (self::MODES as $mode => $label) {
            foreach ($this->cells($totals[$mode] ?? []) as $value) {
                if ($value !== null) {
                    $modes[$mode] = $label;
                    break;
                }
            }
        }
        return $modes;
    }

    protected function cells(array $row): array {
        $row += self::EMPTY;
        return [
            'Strom (kWh)'=>$row['powerTime'] ? $row['electric'] / 3600000 : null,
            'Wärme (kWh)'=>$row['heatTime'] ? $row['heat'] / 3600000 : null,
            'AZ'=>$row['input'] ? $row['paired'] / $row['input'] : null,
            'Laufzeit (h)'=>$row['valid'] ? $row['run'] / 60 : null,
            'Starts'=>$row['transitions'] ? $row['starts'] : null,
        ];
    }
}
