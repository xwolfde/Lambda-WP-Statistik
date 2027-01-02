<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Read one authorized measurement series, never combine devices or calculation versions. */
final class Dashboard {
    public const DEFAULT_PERIOD = 'month';
    public const PERIODS = ['day'=>'24 Stunden', 'week'=>'7 Tage', 'month'=>'30 Tage', 'year'=>'Jahr',
        'season'=>'Heizperiode', 'all'=>'Gesamt', 'custom'=>'Eigener Zeitraum'];
    public const RANGES = ['inherit'=>'Dashboard', 'week'=>'Letzte 7 Tage', 'fortnight'=>'Letzte 14 Tage',
        'month'=>'Letzte 30 Tage', 'lastMonth'=>'Letzter Monat', 'year'=>'Jahr', 'season'=>'Heizperiode',
        'currentSeason'=>'Laufende Heizperiode',
        'lastSeason'=>'Vorherige Heizperiode'];

    private ProfileTime $clock;
    private int $seasonDays;
    private string $defaultPeriod;

    public function __construct(private Accounts $store, private int $actor, ?ProfileTime $clock = null, ?array $settings = null) {
        $this->clock = $clock ?? new ProfileTime($store, $actor);
        $settings ??= (new SiteSettings($store))->read();
        $this->seasonDays = (int) $settings['season_days'];
        $this->defaultPeriod = $settings['default_period'];
    }

    public static function presets(): array {
        return array_diff_key(self::PERIODS, ['custom'=>true]);
    }

    public static function validRange(string $range): bool {
        return isset(self::RANGES[$range]) || preg_match('/^(year:\d{4}|season:\d{4}-\d{2}-\d{2})$/D', $range) === 1;
    }

    public function devices(bool $owned = false): array {
        $devices = [];
        $rows = $this->store->query("SELECT s.tenant_id,s.device_id,s.id,t.name AS tenant,i.name AS plant,
            d.label,i.tz_name,MIN(h.hour_utc) AS first_hour,MAX(h.hour_utc) AS last_hour
            FROM tenant_memberships m JOIN tenants t ON t.id=m.tenant_id
            JOIN devices d ON d.tenant_id=t.id
            JOIN installations i ON i.tenant_id=t.id AND i.id=d.installation_id
            JOIN measurement_series s ON s.tenant_id=t.id AND s.device_id=d.id
            JOIN hourly_metrics h ON h.tenant_id=t.id AND h.device_id=d.id AND h.series_id=s.id
            WHERE m.user_id=? AND m.active AND (?=0 OR m.role_key='admin') AND s.boundary_key='trendlog_raw' AND h.calc_version=?
            GROUP BY s.tenant_id,s.device_id,s.id,t.name,i.name,d.label,i.tz_name
            ORDER BY last_hour DESC,s.tenant_id,s.device_id,s.id", $this->actor, (int) $owned, HourlyMetrics::VERSION);
        foreach ($rows as $row) {
            $devices[implode(':', [$row['tenant_id'], $row['device_id'], $row['id']])] = $row;
        }
        return $devices;
    }

    public function read(array $input): array {
        $devices = $this->devices();
        if (!$devices) {
            return [];
        }
        $selected = $input['series'] ?? array_key_first($devices);
        $period = $input['period'] ?? $this->defaultPeriod;
        Accounts::check(is_string($selected) && isset($devices[$selected]) && is_string($period)
            && isset(self::PERIODS[$period]), 'Diese Auswahl ist nicht verfügbar.');
        return $this->calculate($devices, $selected, $period, $input, true, $this->seasons($devices[$selected]));
    }

    /** Resolve each requested preset once per page, always on the authorized series. */
    public function widgetData(array $overview, array $layout, array $ranges): array {
        $data = [];
        $cache = [];
        $seasons = $overview['seasons'];
        $device = $overview['device'];
        $latest = (new DateTimeImmutable($device['last_hour'], new DateTimeZone('UTC')))
            ->modify('+3599 seconds')->setTimezone($this->clock->zone);
        foreach ($layout as $key => $width) {
            $range = $ranges[$key] ?? 'inherit';
            if ($range === 'inherit' || ($range === $overview['period'] && !in_array($range, ['year','season'], true))) {
                continue;
            }
            if (!isset($cache[$range])) {
                [$period, $selection] = array_pad(explode(':', $range, 2), 2, null);
                $input = [];
                if ($period === 'year' || $period === 'season') {
                    if ($selection !== null) {
                        $input[$period] = $selection;
                    }
                } elseif ($range === 'lastMonth') {
                    $period = 'custom';
                    $input['start'] = $latest->modify('first day of previous month')->format('Y-m-d');
                    $input['end'] = $latest->modify('last day of previous month')->format('Y-m-d');
                } elseif ($range === 'currentSeason' || $range === 'lastSeason') {
                    $period = 'season';
                    foreach ($seasons as $start => $season) {
                        if ($season['open'] === ($range === 'currentSeason')) {
                            $input['season'] = $start;
                            break;
                        }
                    }
                    if (!isset($input['season'])) {
                        $cache[$range] = ['problem'=>$range === 'currentSeason'
                            ? 'Keine laufende Heizperiode im Datenbestand.' : 'Keine abgeschlossene Heizperiode im Datenbestand.'];
                    }
                }
                $cache[$range] ??= $this->calculate($overview['devices'], $overview['selected'], $period,
                    $input, ($ranges['temperatures'] ?? null) === $range && isset($layout['temperatures']), $seasons);
            }
            $data[$key] = $cache[$range];
        }
        return $data;
    }

    private function seasons(array $device): array {
        $rows = $this->store->query('SELECT hour_utc,circuit_target_s,circuit_target_min_x100,circuit_target_max_x100
            FROM hourly_metrics WHERE tenant_id=? AND device_id=? AND series_id=? AND calc_version=? ORDER BY hour_utc',
            $device['tenant_id'], $device['device_id'], $device['id'], HourlyMetrics::VERSION);
        return HeatingSeasons::detect($rows, new DateTimeZone($device['tz_name']), $this->seasonDays);
    }

    private function calculate(array $devices, string $selected, string $period, array $input, bool $plot,
        array $seasons): array {
        $device = $devices[$selected];
        $zone = $this->clock->zone;
        $end = strtotime($device['last_hour'] . ' UTC') + 3600;
        $latest = (new DateTimeImmutable('@' . ($end - 1)))->setTimezone($zone);
        $startDate = $latest->modify('-6 days')->format('Y-m-d');
        $endDate = $latest->format('Y-m-d');
        $earliest = (new DateTimeImmutable($device['first_hour'], new DateTimeZone('UTC')))->setTimezone($zone);
        $years = range((int) $latest->format('Y'), (int) $earliest->format('Y'));
        $year = $input['year'] ?? (string) $years[0];
        $year = is_string($year) && in_array($year, array_map('strval', $years), true) ? $year : null;
        if ($period === 'season') {
            $zone = new DateTimeZone($device['tz_name']);
        }
        $season = $input['season'] ?? array_key_first($seasons);
        $filter = compact('devices','selected','period','device','years','year','seasons','season');
        if ($period === 'year') {
            if (!$year) {
                return $filter + compact('startDate','endDate') + ['problem'=>'Bitte ein verfügbares Kalenderjahr wählen.'];
            }
            $startDate = $year . '-01-01';
            $endDate = min($endDate, $year . '-12-31');
        } elseif ($period === 'season') {
            if (!is_string($season) || !isset($seasons[$season])) {
                return $filter + compact('startDate','endDate') + ['problem'=>$seasons
                    ? 'Bitte eine verfügbare Heizperiode wählen.' : 'Keine Heizperiode erkannt. Erforderliche Anzahl aufeinanderfolgender Heiztage · ' . $this->seasonDays . '.'];
            }
            $startDate = $season;
            $endDate = $seasons[$season]['end'];
        } elseif ($period === 'custom') {
            $startDate = self::dateInput($input['start'] ?? null);
            $endDate = self::dateInput($input['end'] ?? null);
        }
        $calendar = in_array($period, ['custom','year','season'], true);
        if ($calendar) {
            $filter += compact('startDate','endDate');
            if (!$startDate || !$endDate) {
                return $filter + ['problem'=>'Bitte ein gültiges Start- und Enddatum eingeben.'];
            }
            if ($startDate > $endDate) {
                return $filter + ['problem'=>'Das Enddatum darf nicht vor dem Startdatum liegen.'];
            }
            $first = new DateTimeImmutable($startDate, $zone);
            $after = (new DateTimeImmutable($endDate, $zone))->modify('+1 day')->setTime(0, 0);
            $start = $first->getTimestamp();
            $end = $after->getTimestamp();
            if ($start % 3600 || $end % 3600 || $end <= $start) {
                return $filter + ['problem'=>'Die Tagesgrenzen dieser Zeitzone sind mit den UTC-Stundenwerten nicht exakt auswertbar.'];
            }
            $hours = intdiv($end - $start, 3600);
            $step = $startDate === $endDate ? 1 : 24 * (int) ceil($first->diff($after)->days / 31);
        } else {
            $hours = match ($period) {
                'day'=>24, 'week'=>168, 'fortnight'=>336, 'month'=>720,
                'all'=>intdiv($end - strtotime($device['first_hour'] . ' UTC'), 3600),
            };
            $start = $end - $hours * 3600;
            $step = match ($period) {
                'day'=>1, 'week','fortnight','month'=>24, 'all'=>max(1, (int) ceil($hours / 24)),
            };
        }
        $date = gmdate('Y-m-d H:i:s', $start);
        $bounds = [$start];
        $bucket = 'TIMESTAMPDIFF(HOUR,?,h.hour_utc) DIV ?';
        $params = [$date, $step];
        if ($calendar && $step > 1) {
            // Align multi-day buckets with local midnights, including 23/25-hour days.
            $days = intdiv($step, 24);
            $params = [];
            $cases = [];
            for ($cursor = $first->modify("+$days days"); $cursor < $after; $cursor = $cursor->modify("+$days days")) {
                $cases[] = 'WHEN h.hour_utc < ? THEN ' . count($params);
                $bounds[] = $cursor->getTimestamp();
                $params[] = gmdate('Y-m-d H:i:s', $cursor->getTimestamp());
            }
            $bucket = 'CASE ' . implode(' ', $cases) . ' ELSE ' . count($params) . ' END';
        } else {
            for ($stamp = $start + $step * 3600; $stamp < $end; $stamp += $step * 3600) {
                $bounds[] = $stamp;
            }
        }
        $bounds[] = $end;
        $sums = $this->store->query("SELECT $bucket AS bucket,
            SUM(observed_s) AS observed,SUM(heat_s) AS heat,SUM(electric_s) AS electric,
            SUM(heat_positive_ws) AS positive,SUM(heat_negative_ws) AS negative,SUM(electric_ws) AS energy,
            SUM(paired_s) AS paired,SUM(paired_heat_ws) AS paired_heat,SUM(paired_electric_ws) AS paired_power,
            SUM(compressor_valid_s) AS valid,SUM(compressor_on_s) AS running,SUM(compressor_starts) AS starts,
            SUM((quality_flags & 2)<>0) AS invalid,SUM((quality_flags & 4)<>0) AS conflicts,
            SUM((quality_flags & 8)<>0) AS uncertain,SUM((quality_flags & 16)<>0) AS boundary,
            SUM((quality_flags & 32)<>0) AS unknown,
            SUM(circuit_flow_s) AS flowTime,SUM(circuit_flow_sum_x100s) AS flowSum,
            SUM(circuit_target_s) AS targetTime,SUM(circuit_target_sum_x100s) AS targetSum,
            SUM(dhw_top_s) AS topTime,SUM(dhw_top_sum_x100s) AS topSum,
            SUM(dhw_bottom_s) AS bottomTime,SUM(dhw_bottom_sum_x100s) AS bottomSum,
            SUM(dhw_valid_s) AS chargeTime,SUM(dhw_charge_s) AS chargeRun,SUM(dhw_starts) AS chargeStarts,
            SUM(ambient_s) AS outdoorTime,SUM(ambient_sum_x100s) AS outdoorSum,
            MIN(ambient_min_x100) AS outdoorMin,MAX(ambient_max_x100) AS outdoorMax,
            SUM(spread_s) AS spreadTime,SUM(spread_sum_x100s) AS spreadSum,
            MIN(spread_min_x100) AS spreadMin,MAX(spread_max_x100) AS spreadMax,
            SUM(modulation_s) AS loadTime,SUM(modulation_sum_x100s) AS loadSum,
            MIN(modulation_min_x100) AS loadMin,MAX(modulation_max_x100) AS loadMax,
            SUM(state_valid_s) AS stateTime,SUM(defrost_s) AS defrostTime,SUM(defrost_starts) AS defrostStarts,
            SUM(buffer_top_s) AS bufferTime,SUM(buffer_top_sum_x100s) AS bufferSum,
            SUM(buffer_bottom_s) AS lowerTime,SUM(buffer_bottom_sum_x100s) AS lowerSum
            FROM hourly_metrics h JOIN tenant_memberships m ON m.tenant_id=h.tenant_id
            WHERE m.user_id=? AND m.active AND h.tenant_id=? AND h.device_id=? AND h.series_id=?
            AND h.calc_version=? AND h.hour_utc>=? AND h.hour_utc<? GROUP BY bucket",
            ...array_merge($params, [$this->actor, $device['tenant_id'], $device['device_id'], $device['id'],
                HourlyMetrics::VERSION, $date, gmdate('Y-m-d H:i:s', $end)]));
        $total = $bins = [];
        while ($row = $sums->fetch(\PDO::FETCH_ASSOC)) {
            $index = (int) $row['bucket'];
            unset($row['bucket']);
            foreach ($row as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $total[$key] = match (true) {
                    str_ends_with($key, 'Min')=>min($total[$key] ?? PHP_INT_MAX, (int) $value),
                    str_ends_with($key, 'Max')=>max($total[$key] ?? PHP_INT_MIN, (int) $value),
                    default=>($total[$key] ?? 0) + (int) $value,
                };
            }
            $bins[$index] = $row;
        }
        if (!$total) {
            return $filter + compact('startDate','endDate') + ['problem'=>'Für diesen Zeitraum liegen keine Stundenwerte vor. Bitte einen anderen Zeitraum wählen.'];
        }
        $summary = self::metrics($total, $hours * 3600);
        $intervals = [];
        for ($index = 0; isset($bounds[$index + 1]); $index++) {
            $from = $bounds[$index];
            $until = $bounds[$index + 1];
            $intervals[] = ['from'=>$this->clock->format($from), 'until'=>$this->clock->format($until)]
                + self::metrics($bins[$index] ?? [], $until - $from);
        }
        $temperatures = $plot ? Widgets\Temperatures::points($this->store, $this->actor, $this->clock, $device, $start, $end) : [];
        if ($temperatures) {
            $temperatures['dateOnly'] = $calendar
                ? $first->diff($after)->days >= 30 || $first->modify('+1 month') <= $after
                : $hours >= 720;
        }
        return $filter + compact('startDate','endDate','summary','intervals','temperatures','start','end');
    }

    /** Bound the number of points and weight each sensor by its own valid duration. */
    private static function dateInput(mixed $value): string {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || $parts[1] < 1000 || $parts[1] > 9998 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return '';
        }
        return $value;
    }

    private static function metrics(array $s, int $seconds): array {
        $observed = (int) ($s['observed'] ?? 0);
        foreach (['outdoor','spread','load','buffer','lower'] as $name) {
            $time = (int) ($s[$name . 'Time'] ?? 0);
            $s[$name] = $time ? $s[$name . 'Sum'] / (100 * $time) : null;
        }
        return [
            'defrost'=>empty($s['stateTime']) ? null : $s['defrostTime'] / 60,
            'defrostCount'=>empty($s['stateTime']) ? null : (int) $s['defrostStarts'],
            'defrostShare'=>empty($s['stateTime']) ? null : 100 * $s['defrostTime'] / $s['stateTime'],
            'heating'=>empty($s['flowTime']) ? null : $s['flowSum'] / (100 * $s['flowTime']),
            'target'=>empty($s['targetTime']) ? null : $s['targetSum'] / (100 * $s['targetTime']),
            'water'=>empty($s['topTime']) ? null : $s['topSum'] / (100 * $s['topTime']),
            'bottom'=>empty($s['bottomTime']) ? null : $s['bottomSum'] / (100 * $s['bottomTime']),
            'charge'=>empty($s['chargeTime']) ? null : $s['chargeRun'] / 3600,
            'loads'=>empty($s['chargeTime']) ? null : (int) $s['chargeStarts'],
            'chargeCoverage'=>100 * ($s['chargeTime'] ?? 0) / $seconds,
            'net'=>empty($s['heat']) ? null : ($s['positive'] + $s['negative']) / 3600000,
            'gross'=>empty($s['heat']) ? null : $s['positive'] / 3600000,
            'loss'=>empty($s['heat']) ? null : $s['negative'] / 3600000,
            'power'=>empty($s['electric']) ? null : $s['energy'] / 3600000,
            'ratio'=>empty($s['paired_power']) ? null : $s['paired_heat'] / $s['paired_power'],
            'pairedHeat'=>empty($s['paired']) ? null : $s['paired_heat'] / 3600000,
            'pairedPower'=>empty($s['paired']) ? null : $s['paired_power'] / 3600000,
            'pairedCoverage'=>100 * ($s['paired'] ?? 0) / $seconds,
            'runtime'=>empty($s['valid']) ? null : $s['running'] / 3600,
            'cycles'=>empty($s['valid']) ? null : (int) $s['starts'],
            'duty'=>empty($s['valid']) ? null : 100 * $s['running'] / $s['valid'],
            'validCoverage'=>100 * ($s['valid'] ?? 0) / $seconds,
            'coverage'=>100 * $observed / $seconds,
            'missing'=>($seconds - $observed) / 60,
        ] + $s;
    }
}
