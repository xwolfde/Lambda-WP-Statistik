<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Rebuild a single series in bounded batches under the caller's device lock. */
final class HourlyAggregation {
    private array $statements = [];
    private int $hours = 0;
    private int $events = 0;

    public function __construct(private Accounts $store, private string $directory) {
    }

    private function read(array $import): array {
        $key = $import['archive_key'];
        Accounts::check(preg_match('/^[a-f0-9]{32}\.gz$/D', $key), 'Unzulässiger Archivschlüssel.');
        $data = @file_get_contents($this->directory . '/' . $key, false, null, 0, TrendUpload::MAX_LOG + 65536);
        $raw = $data ? @gzdecode($data, TrendUpload::MAX_LOG + 1) : false;
        Accounts::check($raw && hash('sha256', $raw, true) === $import['sha256'], 'Archivprüfung fehlgeschlagen.');
        return explode("\n", $raw);
    }

    /** Exclude both sides of unresolved conflicts. A later source may have no accepted range. */
    private function conflicts(int $tenant, int $device): array {
        $issues = $this->store->query("SELECT j.import_id,j.line_from,j.line_to,i.archive_key,i.sha256,i.tz_name
            FROM import_issues j JOIN imports i ON i.tenant_id=j.tenant_id AND i.device_id=j.device_id AND i.id=j.import_id
            JOIN data_sources d ON d.tenant_id=i.tenant_id AND d.device_id=i.device_id AND d.id=i.source_id
            WHERE j.tenant_id=? AND j.device_id=? AND d.source_kind='trendlog' AND j.issue_code='conflict'
            AND j.resolution IS NULL ORDER BY j.import_id", $tenant, $device);
        $result = [];
        $last = null;
        foreach ($issues as $issue) {
            if ($last !== $issue['import_id']) {
                $lines = $this->read($issue);
                $zone = new DateTimeZone($issue['tz_name']);
                $last = $issue['import_id'];
            }
            for ($n = $issue['line_from']; $n <= $issue['line_to']; $n++) {
                $local = trim(explode(';', $lines[$n - 1], 2)[0], " \t\"");
                $date = DateTimeImmutable::createFromFormat('!H:i d.m.Y', $local, $zone);
                Accounts::check($date, 'Konfliktzeit fehlt.');
                $result[$date->getTimestamp()] = true;
            }
        }
        return $result;
    }

    /** Read one coherent minute, using the same exclusions as the hourly rebuild. */
    public function latest(int $actor, int $tenant, int $device, int $series): array {
        $ranges = $this->store->query("SELECT r.import_id,r.end_utc,r.line_from,r.line_to
            FROM source_ranges r JOIN tenant_memberships m ON m.tenant_id=r.tenant_id
            WHERE m.user_id=? AND m.active AND r.tenant_id=? AND r.device_id=? AND r.series_id=?
            ORDER BY r.end_utc DESC", $actor, $tenant, $device, $series);
        $conflicts = null;
        foreach ($ranges as $range) {
            $time = strtotime($range['end_utc'] . ' UTC') - 60;
            if ($conflicts === null) {
                $flags = $this->store->query('SELECT quality_flags FROM hourly_metrics WHERE tenant_id=?
                    AND device_id=? AND series_id=? AND hour_utc=? AND calc_version=?',
                    $tenant, $device, $series, gmdate('Y-m-d H:00:00', $time), HourlyMetrics::VERSION)->fetchColumn();
                $conflicts = ($flags === false || ($flags & HourlyMetrics::CONFLICT)) ? $this->conflicts($tenant, $device) : [];
            }
            for ($n = $range['line_to']; $n >= $range['line_from']; $n--, $time -= 60) {
                if (isset($conflicts[$time])) {
                    continue;
                }
                $import = $this->store->query("SELECT archive_key,sha256,header_json FROM imports
                    WHERE tenant_id=? AND device_id=? AND id=? AND state='complete'",
                    $tenant, $device, $range['import_id'])->fetch();
                Accounts::check($import, 'Archivindex unvollständig.');
                $line = $this->read($import)[$n - 1] ?? '';
                Accounts::check($line !== '', 'Archivzeile fehlt.');
                $values = str_getcsv($line, ';', '"', '');
                $columns = json_decode($import['header_json'], true, 16, JSON_THROW_ON_ERROR);
                return ['time'=>$time, 'modules'=>PlantStatus::modules($columns, $values)];
            }
        }
        return [];
    }

    /** Restrict archive reads to authorized ranges overlapping the requested UTC window. */
    public function minutes(int $actor, int $tenant, int $device, int $series, int $start, int $end): \Generator {
        $ranges = $this->store->query("SELECT r.import_id,r.first_utc,r.line_from,r.line_to
            FROM source_ranges r JOIN tenant_memberships m ON m.tenant_id=r.tenant_id
            WHERE m.user_id=? AND m.active AND r.tenant_id=? AND r.device_id=? AND r.series_id=?
            AND r.first_utc<? AND r.end_utc>? ORDER BY r.first_utc",
            $actor, $tenant, $device, $series, gmdate('Y-m-d H:i:s', $end), gmdate('Y-m-d H:i:s', $start));
        $last = $conflicts = null;
        $header = null;
        foreach ($ranges as $range) {
            $conflicts ??= $this->conflicts($tenant, $device);
            if ($last !== $range['import_id']) {
                $last = $range['import_id'];
                $import = $this->store->query('SELECT archive_key,sha256,header_json FROM imports
                    WHERE tenant_id=? AND device_id=? AND id=?', $tenant, $device, $last)->fetch();
                Accounts::check($import, 'Archivindex unvollständig.');
                $header = json_decode($import['header_json'], true, 16, JSON_THROW_ON_ERROR);
                $lines = $this->read($import);
            }
            $stamp = strtotime($range['first_utc'] . ' UTC');
            for ($n = $range['line_from']; $n <= $range['line_to'] && $stamp < $end; $n++, $stamp += 60) {
                if ($stamp < $start || isset($conflicts[$stamp])) {
                    continue;
                }
                $line = $lines[$n - 1] ?? '';
                Accounts::check($line !== '', 'Archivzeile fehlt.');
                yield [$stamp, str_contains($line, '"') ? str_getcsv($line, ';', '"', '') : explode(';', $line), $header];
                $header = null;
            }
        }
    }

    public function uptime(int $actor, array $device, int $year, DateTimeZone $zone): array {
        $start = new DateTimeImmutable("$year-01-01", $zone);
        $minutes = $this->minutes($actor, $device['tenant_id'], $device['device_id'], $device['id'],
            $start->getTimestamp(), $start->modify('+1 year')->getTimestamp());
        return UptimeBar::year($minutes, $year, $zone);
    }

    public function split(int $actor, int $tenant, int $device, int $series, int $start, int $end,
        ?ElectricityTariff $tariff = null): EnergySplit {
        $split = new EnergySplit();
        foreach ($this->minutes($actor, $tenant, $device, $series, $start, $end) as [$stamp, $fields, $header]) {
            if ($header !== null) {
                $split->header($header);
            }
            $split->add($fields, $tariff?->at($stamp));
        }
        return $split;
    }

    /** Supplement the hourly series only for selected channels outside the hourly schema. */
    public function extraTemperatures(int $actor, array $window, array $channels, ?array $selected = null): array {
        // Unselected channels need only one valid sample to enable their checkbox.
        $selected ??= $channels;
        $pending = $channels;
        $device = $window['device'];
        $start = $window['start'];
        $seconds = $window['temperatures']['step'] * 3600;
        $values = $positions = [];
        $minutes = $this->minutes($actor, $device['tenant_id'], $device['device_id'], $device['id'], $start, $window['end']);
        foreach ($minutes as [$stamp, $fields, $header]) {
            if ($header !== null) {
                $positions = [];
                foreach ($header as $i => $column) {
                    $id = str_replace('.', '_', $column['key']) . '_' . (int) $column['no'];
                    if (isset($pending[$id])) {
                        $positions[$id] = $i + 1;
                    }
                }
            }
            $bucket = intdiv($stamp - $start, $seconds);
            foreach ($positions as $id => $index) {
                $value = $fields[$index] ?? null;
                if (!is_numeric($value) || $value < -100 || $value > 200) {
                    continue;
                }
                if (!isset($selected[$id])) {
                    unset($pending[$id], $positions[$id]);
                }
                $values[$bucket][$id] = ($values[$bucket][$id] ?? 0) + (float) $value;
                $values[$bucket][$id . '_s'] = ($values[$bucket][$id . '_s'] ?? 0) + 60;
            }
            if (!$pending) {
                break;
            }
        }
        foreach ($values as $bucket => $row) {
            foreach ($channels as $id => $label) {
                if (isset($row[$id])) {
                    $values[$bucket][$id] = $row[$id] * 60 / $row[$id . '_s'];
                }
            }
        }
        return $values;
    }

    /** Include adjacent transitions and whole events intersecting either window edge. */
    private function bounds(array $ids, array $state): array {
        if (!$state || (int) $state['calc_version'] !== HourlyMetrics::VERSION) {
            return [0, 253402300740];
        }
        if (!$state['dirty_from']) {
            return [];
        }
        $from = max(0, strtotime($state['dirty_from'] . ' UTC') - 3600);
        $until = strtotime($state['dirty_until'] . ' UTC') + 3600;
        $from -= $from % 3600;
        $until = (int) ceil($until / 3600) * 3600;
        $where = ' FROM operating_events WHERE tenant_id=? AND device_id=? AND series_id=?';
        do {
            $before = gmdate('Y-m-d H:i:s', $from);
            $first = $this->store->query('SELECT MIN(start_utc)' . $where .
                ' AND start_utc<? AND (end_utc IS NULL OR end_utc>=?)', ...[...$ids, $before, $before])->fetchColumn();
            if ($first) {
                $from = strtotime(substr($first, 0, 13) . ':00:00 UTC');
            }
        } while ($first);
        do {
            $after = gmdate('Y-m-d H:i:s', $until);
            $last = $this->store->query("SELECT MAX(COALESCE(end_utc,'9999-12-31 23:59:00'))" . $where .
                ' AND start_utc<? AND (end_utc IS NULL OR end_utc>=?)', ...[...$ids, $after, $after])->fetchColumn();
            if ($last) {
                $until = min(253402300740, strtotime(substr($last, 0, 13) . ':00:00 UTC') + 3600);
            }
        } while ($last && $until < 253402300740);
        return [$from, $until];
    }

    /** Dirty markers and aggregate replacements commit together. */
    public function rebuild(int $tenant, int $device): array {
        $a = $this->store;
        Accounts::check($a->db->inTransaction());
        $series = $a->query("SELECT id FROM measurement_series WHERE tenant_id=? AND device_id=?
            AND boundary_key='trendlog_raw' FOR UPDATE", $tenant, $device)->fetchColumn();
        Accounts::check($series, 'Keine Trendlog-Messreihe vorhanden.');
        $ids = [$tenant, $device, $series];
        $this->hours = $this->events = 0;
        $state = $a->query('SELECT * FROM aggregation_state WHERE tenant_id=? AND device_id=? AND series_id=? FOR UPDATE',
            ...$ids)->fetch();
        $bounds = $this->bounds($ids, $state ?: []);
        if (!$bounds) {
            return [0, 0];
        }
        [$from, $until] = $bounds;
        $conflicts = $this->conflicts($tenant, $device);
        $uncertain = [];
        foreach ($a->query("SELECT import_id,line_from,line_to FROM import_issues WHERE tenant_id=? AND device_id=?
            AND issue_code='inferred_standard_time'", $tenant, $device) as $issue) {
            for ($n = $issue['line_from']; $n <= $issue['line_to']; $n++) {
                $uncertain[$issue['import_id']][$n] = true;
            }
        }
        $startDate = gmdate('Y-m-d H:i:s', $from);
        $endDate = gmdate('Y-m-d H:i:s', $until);
        $ranges = $a->query('SELECT import_id,first_utc,end_utc,line_from,line_to FROM source_ranges
            WHERE tenant_id=? AND device_id=? AND series_id=? AND first_utc<? AND end_utc>?
            ORDER BY first_utc', ...[...$ids, $endDate, gmdate('Y-m-d H:i:s', max(0, $from - 60))]);
        $hasLater = (bool) $a->query('SELECT 1 FROM source_ranges WHERE tenant_id=? AND device_id=?
            AND series_id=? AND end_utc>? LIMIT 1', ...[...$ids, $endDate])->fetchColumn();
        foreach (['hourly_metrics'=>'hour_utc','operating_events'=>'start_utc'] as $table => $column) {
            $a->query("DELETE FROM $table WHERE tenant_id=? AND device_id=? AND series_id=? AND $column>=? AND $column<?",
                ...[...$ids, $startDate, $endDate]);
        }
        $calc = new HourlyMetrics();
        $last = null;
        foreach ($ranges as $range) {
            $id = $range['import_id'];
            if ($last !== $id) {
                $import = $a->query('SELECT archive_key,sha256,header_json FROM imports
                    WHERE tenant_id=? AND device_id=? AND id=?', $tenant, $device, $id)->fetch();
                Accounts::check($import, 'Archivindex unvollständig.');
                $positions = HourlyMetrics::positions(json_decode($import['header_json'], true, 16, JSON_THROW_ON_ERROR));
                $lines = $this->read($import);
                $last = $id;
            }
            $stamp = strtotime($range['first_utc'] . ' UTC');
            Accounts::check(gmdate('Y-m-d H:i:s', $stamp + 60 * ($range['line_to'] - $range['line_from'] + 1))
                === $range['end_utc'], 'Ungültige Zeitspanne im Archivindex.');
            $skip = max(0, intdiv($from - 60 - $stamp, 60));
            $stamp += $skip * 60;
            for ($n = $range['line_from'] + $skip; $n <= $range['line_to'] && $stamp < $until; $n++, $stamp += 60) {
                $line = $lines[$n - 1] ?? '';
                Accounts::check($line !== '', 'Archivzeile fehlt.');
                $fields = str_contains($line, '"') ? str_getcsv($line, ';', '"', '') : explode(';', $line);
                $flags = isset($uncertain[$id][$n]) ? HourlyMetrics::UNCERTAIN : 0;
                if (isset($conflicts[$stamp])) {
                    $flags |= HourlyMetrics::CONFLICT;
                }
                if ($stamp < $from) {
                    $calc->prime($stamp, $fields, $positions, $flags);
                    continue;
                }
                $calc->add($stamp, $fields, $positions, $flags);
                if (count($calc->hours) >= 100 || count($calc->events) >= 500) {
                    $this->flush($calc, $ids);
                }
            }
        }
        $calc->finish($hasLater);
        $this->flush($calc, $ids);
        $a->query('INSERT INTO aggregation_state(tenant_id,device_id,series_id,calc_version)
            VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE calc_version=?,dirty_from=NULL,dirty_until=NULL',
            ...[...$ids, HourlyMetrics::VERSION, HourlyMetrics::VERSION]);
        return [$this->hours, $this->events];
    }

    private function flush(HourlyMetrics $calc, array $ids): void {
        $this->hours += count($calc->hours);
        $this->events += count($calc->events);
        $this->insert('hourly_metrics', $ids, $calc->hours);
        $this->insert('operating_events', $ids, $calc->events);
        $calc->hours = $calc->events = [];
    }

    /** Identifiers come only from the fixed accumulator layout. Bind all values. */
    private function insert(string $table, array $ids, array $rows): void {
        if (!$rows) {
            return;
        }
        $columns = 'tenant_id,device_id,series_id,' . implode(',', array_keys($rows[0]));
        $tuple = '(' . implode(',', array_fill(0, count($rows[0]) + 3, '?')) . ')';
        $sql = "INSERT INTO $table ($columns) VALUES " . implode(',', array_fill(0, count($rows), $tuple));
        if (($table === 'hourly_metrics' && count($rows) === 100) || ($table === 'operating_events' && count($rows) === 500)) {
            $this->statements[$table] ??= $this->store->db->prepare($sql);
            $statement = $this->statements[$table];
        } else {
            $statement = $this->store->db->prepare($sql);
        }
        $params = [];
        foreach ($rows as $row) {
            array_push($params, ...$ids, ...array_values($row));
        }
        $statement->execute($params);
    }
}
