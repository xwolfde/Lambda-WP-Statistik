<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeZone;
use DomainException;

final class TrendImports {
    private const MAP = ['circuit'=>'circuits', 'boiler'=>'hot_water', 'buffer'=>'buffers'];
    private const FORMAT = 'trend-2';

    public function __construct(private Accounts $store, private int $actor, private Config $config) {
    }

    public function targets(): array {
        $plants = new Installations($this->store, $this->actor);
        $inventory = $plants->overview();
        $targets = [];
        foreach ($plants->memberships() as $member) {
            if (!in_array($member['role_key'], ['admin','editor'], true)) {
                continue;
            }
            $tenant = $member['id'];
            foreach ($inventory[$tenant] ?? [] as $installation => $plant) {
                foreach ($plant['devices'] as $device => $current) {
                    $targets[$tenant . ':' . $device] = compact('tenant','installation','device','current') + [
                        'title'=>implode(' · ', [$member['name'], $plant['name'], $current['label'], $plant['timezone']]),
                        'admin'=>$member['role_key'] === 'admin', 'revision'=>$plant['revision'],
                    ];
                }
            }
        }
        return $targets;
    }

    public function apply(array $target, array $input): void {
        Accounts::check($target['admin'], 'Nur Anlagenbesitzer können Vorschläge übernehmen.');
        [, $values] = $this->suggestions($target['tenant'], $target['device']);
        $changes = array_intersect_key($input, array_flip(self::MAP));
        Accounts::check($changes && !array_diff_assoc($changes, $values), 'Bitte aktuelle Vorschläge auswählen.');
        (new Installations($this->store, $this->actor))->save([
            'tenant'=>(string) $target['tenant'], 'installation'=>(string) $target['installation'],
            'device'=>(string) $target['device'], 'revision'=>$input['revision'] ?? '',
        ] + $changes + $target['current'], 'trendlog');
    }

    public function samples(array $device, int $start, int $end): \Generator {
        $tenant = (int) $device['tenant_id'];
        $archive = new HourlyAggregation($this->store, $this->directory($tenant, false));
        return $archive->minutes($this->actor, $tenant, $device['device_id'], $device['id'], $start, $end);
    }

    public function energySplit(array $device, int $start, int $end, ?ElectricityTariff $tariff = null): EnergySplit {
        $tenant = (int) $device['tenant_id'];
        $archive = new HourlyAggregation($this->store, $this->directory($tenant, false));
        return $archive->split($this->actor, $tenant, $device['device_id'], $device['id'], $start, $end, $tariff);
    }

    public function extraTemperatures(array $window, array $channels, ?array $selected = null): array {
        $archive = new HourlyAggregation($this->store, $this->directory((int) $window['device']['tenant_id'], false));
        return $archive->extraTemperatures($this->actor, $window, $channels, $selected);
    }

    public function uptime(array $device, int $year, DateTimeZone $zone): array {
        $archive = new HourlyAggregation($this->store, $this->directory((int) $device['tenant_id'], false));
        return $archive->uptime($this->actor, $device, $year, $zone);
    }

    public function latest(array $device): array {
        $tenant = (int) $device['tenant_id'];
        $archive = new HourlyAggregation($this->store, $this->directory($tenant, false));
        return $archive->latest($this->actor, $tenant, $device['device_id'], $device['id']);
    }

    public function existingDirectory(int $tenant): string {
        return $this->directory($tenant, false);
    }

    private function directory(int $tenant, bool $create = true): string {
        $base = $this->config->archiveDir;
        $error = 'Privates Archiv nicht verfügbar. Bitte IMPORT_ARCHIVE_DIR und Schreibrechte prüfen.';
        Accounts::check($tenant > 0, $error);
        $path = $base . '/' . $tenant;
        foreach ([$base, $path] as $dir) {
            Accounts::check(!is_link($dir) && (is_dir($dir) || ($create && (@mkdir($dir, 0700) || is_dir($dir)))), $error);
            $real = realpath($dir);
            Accounts::check($real !== false, $error);
            if ($this->config->localArchive) {
                $parent = $dir === $base ? dirname(__DIR__) : $archiveRoot;
                Accounts::check(dirname($real) === $parent && basename($real) === basename($dir), $error);
                if ($dir === $base) {
                    $archiveRoot = $real;
                    $this->protectArchive($real, $create);
                }
                continue;
            }
            foreach ([Config::ROOT, $_SERVER['DOCUMENT_ROOT'] ?? Config::ROOT] as $root) {
                $root = realpath($root);
                Accounts::check($root && !str_starts_with(strtolower($real . DIRECTORY_SEPARATOR),
                    strtolower(rtrim($root, '/\\') . DIRECTORY_SEPARATOR)), $error);
            }
        }
        return $real;
    }

    /** Refuse to store data unless the dedicated directory has its own deny rule. */
    private function protectArchive(string $base, bool $create): void {
        $path = $base . '/.htaccess';
        $rules = "RewriteEngine On\nRewriteRule ^ - [F]\n";
        $error = 'Archivschutz fehlt oder wurde geändert. Bitte .htaccess im Archivordner prüfen.';
        if ($create && !file_exists($path) && !is_link($path)) {
            $file = @fopen($path, 'xb');
            if ($file) {
                try {
                    Accounts::check(fwrite($file, $rules) === strlen($rules), $error);
                } finally {
                    fclose($file);
                }
            }
        }
        Accounts::check(!is_link($path) && is_file($path)
            && @file_get_contents($path, false, null, 0, 256) === $rules, $error);
    }

    private function access(int $tenant, int $device, bool $lock): string {
        $zone = $this->store->query("SELECT i.tz_name FROM installations i
            JOIN devices d ON d.tenant_id=i.tenant_id AND d.installation_id=i.id
            JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
            WHERE i.tenant_id=? AND d.id=? AND m.user_id=? AND m.active AND m.role_key IN ('admin','editor')"
            . ($lock ? ' FOR UPDATE' : ''), $tenant, $device, $this->actor)->fetchColumn();
        Accounts::check($zone, 'Keine Importberechtigung für dieses Gerät.');
        return $zone;
    }

    /** Persist the affected UTC span in the same transaction as its source ranges. */
    private function invalidate(int $tenant, int $device, int $series, string $first, string $end): void {
        $this->store->query('INSERT INTO aggregation_state(tenant_id,device_id,series_id,dirty_from,dirty_until,calc_version)
            VALUES(?,?,?,?,?,0) ON DUPLICATE KEY UPDATE
            dirty_from=LEAST(COALESCE(dirty_from,?),?),dirty_until=GREATEST(COALESCE(dirty_until,?),?)',
            $tenant, $device, $series, $first, $end, $first, $first, $end, $end);
    }

    public function upload(int $tenant, int $device, array $file, ?array &$companion = null): string {
        $this->access($tenant, $device, false);
        $new = $skipped = $accepted = $duplicates = $rejected = $invalid = $inferred = $updated = 0;
        $note = '';
        $started = hrtime(true);
        $limit = (int) ini_get('max_execution_time');
        try {
            foreach (TrendUpload::logs($file, $companion) as $index => $raw) {
                if ($limit > 0 && ($new || $invalid) && hrtime(true) - $started > $limit * 800000000) {
                    $note = ' Zeitlimit fast erreicht. Bitte dasselbe ZIP erneut hochladen, um fortzufahren.';
                    break;
                }
                try {
                    $result = $this->save($tenant, $device, $raw);
                } catch (DomainException $error) {
                    if ($error->getCode() !== 422) {
                        throw $error;
                    }
                    $invalid++;
                    $note = " Eintrag $index: " . $error->getMessage();
                    continue;
                }
                if (!$result) {
                    $skipped++;
                    continue;
                }
                if ($result[4]) {
                    $updated++;
                } else {
                    $new++;
                }
                $inferred += $result[3];
                $accepted += $result[0];
                $duplicates += $result[1];
                $rejected += $result[2];
            }
        } catch (DomainException $error) {
            $note = ' Abbruch: ' . $error->getMessage();
        }
        if ($new || $updated || $skipped) {
            $db = $this->store->db;
            try {
                $db->beginTransaction();
                $this->access($tenant, $device, true);
                $aggregation = new HourlyAggregation($this->store, $this->directory($tenant));
                [$hours, $events] = $aggregation->rebuild($tenant, $device);
                $db->commit();
                $note .= " Neu berechnet: $hours UTC-Stunden · $events Betriebsereignisse.";
            } catch (\Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Stundenaggregation fehlgeschlagen: ' . get_class($error) . ' ' . $error->getCode());
                $note .= ' Stundenwerte nicht aktualisiert. Bitte Archiv und Datenbank prüfen und Upload wiederholen.';
            }
        }
        if ($companion !== null) {
            $note .= isset($companion['error']) ? ' oszisettings.csv nicht übernommen. ' . $companion['error']
                : ' oszisettings.csv erkannt. Bitte die Kurvenauswahl prüfen.';
        }
        return "Neue Logs: $new · Bereits vorhanden: $skipped · Ungültige Logs: $invalid · Neue Minuten: $accepted"
            . " · Doppelte Minuten: $duplicates · Ausgeschlossene Zeilen: $rejected."
            . " Aktualisierte Logs: $updated · Abgeleitete Winterzeitstunden: $inferred." . $note;
    }

    /** Commit each log independently so an interrupted batch can be uploaded again. */
    private function save(int $tenant, int $device, string $raw): array {
        $a = $this->store;
        $a->db->beginTransaction();
        $written = null;
        try {
            $zone = $this->access($tenant, $device, true);
            $hash = hash('sha256', $raw, true);
            $source = $a->query("SELECT id FROM data_sources WHERE tenant_id=? AND device_id=? AND source_kind='trendlog'",
                $tenant, $device)->fetchColumn();
            $existing = $source ? $a->query('SELECT * FROM imports WHERE tenant_id=? AND device_id=? AND source_id=? AND sha256=?',
                $tenant, $device, $source, $hash)->fetch() : false;
            if ($existing && ($existing['parser_version'] !== 'trend-1' || (int) $existing['rejected_rows'] !== 60
                || $existing['duplicate_rows'] || $existing['tz_name'] !== $zone)) {
                $a->db->commit();
                return [];
            }
            try {
                $log = new TrendLog($raw, new DateTimeZone($zone));
            } catch (DomainException $error) {
                throw new DomainException($error->getMessage(), 422);
            }
            $dir = $this->directory($tenant);
            if ($existing) {
                $result = $this->upgrade($tenant, $device, $existing, $log, $dir);
                $a->db->commit();
                return $result;
            }
            $first = gmdate('Y-m-d H:i:s', array_key_first($log->rows));
            $end = gmdate('Y-m-d H:i:s', array_key_last($log->rows) + 60);
            if (!$source) {
                $source = 1 + (int) $a->query('SELECT MAX(id) FROM data_sources WHERE tenant_id=? AND device_id=?',
                    $tenant, $device)->fetchColumn();
                $a->query("INSERT INTO data_sources VALUES(?,?,?,'trendlog')", $tenant, $device, $source);
            }
            $series = $a->query("SELECT id FROM measurement_series WHERE tenant_id=? AND device_id=? AND boundary_key='trendlog_raw'",
                $tenant, $device)->fetchColumn();
            if (!$series) {
                $series = 1 + (int) $a->query('SELECT MAX(id) FROM measurement_series WHERE tenant_id=? AND device_id=?',
                    $tenant, $device)->fetchColumn();
                $a->query("INSERT INTO measurement_series VALUES(?,?,?,'Trendlog','trendlog_raw')", $tenant, $device, $series);
            }
            $overlaps = $a->query('SELECT i.archive_key,i.sha256,i.tz_name,JSON_ARRAYAGG(JSON_ARRAY(r.line_from,r.line_to)) AS spans FROM source_ranges r JOIN imports i
                ON i.tenant_id=r.tenant_id AND i.device_id=r.device_id AND i.id=r.import_id
                WHERE r.tenant_id=? AND r.device_id=? AND r.series_id=? AND r.first_utc<? AND r.end_utc>? GROUP BY i.tenant_id,i.device_id,i.id',
                $tenant, $device, $series, $end, $first);
            foreach ($overlaps as $old) {
                Accounts::check(preg_match('/^[a-f0-9]{32}\.gz$/D', $old['archive_key']));
                $bytes = @file_get_contents($dir . '/' . $old['archive_key']);
                $original = $bytes ? @gzdecode($bytes, TrendUpload::MAX_LOG + 1) : false;
                Accounts::check($original && hash('sha256', $original, true) === $old['sha256'], 'Archivprüfung fehlgeschlagen.');
                $previous = new TrendLog($original, new DateTimeZone($old['tz_name']));
                $used = [];
                foreach (json_decode($old['spans'], true) as [$from, $to]) {
                    for ($line = $from; $line <= $to; $line++) {
                        $used[$line] = true;
                    }
                }
                foreach (array_intersect_key($log->rows, $previous->rows) as $stamp => [$line, $digest]) {
                    if (!isset($used[$previous->rows[$stamp][0]])) {
                        continue;
                    }
                    $log->issues[$line] = $previous->rows[$stamp][1] === $digest ? 'duplicate' : 'conflict';
                    unset($log->rows[$stamp]);
                }
            }
            $id = 1 + (int) $a->query('SELECT MAX(id) FROM imports WHERE tenant_id=? AND device_id=?',
                $tenant, $device)->fetchColumn();
            $key = bin2hex(random_bytes(16)) . '.gz';
            $accepted = count($log->rows);
            $duplicates = array_count_values($log->issues)['duplicate'] ?? 0;
            $rejected = count($log->issues) - $duplicates;
            $a->query('INSERT INTO imports(tenant_id,device_id,id,source_id,sha256,archive_key,parser_version,header_json,
                tz_name,state,first_utc,end_utc,total_rows,accepted_rows,duplicate_rows,rejected_rows,created_utc)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())', $tenant, $device, $id, $source, $hash, $key,
                self::FORMAT, json_encode($log->columns, JSON_THROW_ON_ERROR), $zone, $accepted ? 'complete' : 'review',
                $first, $end, $log->total, $accepted, $duplicates, $rejected);
            $this->index($tenant, $device, $series, $id, $log);
            $this->invalidate($tenant, $device, $series, $first, $end);
            $file = @fopen($dir . '/' . $key, 'xb');
            Accounts::check($file, 'Archivdatei konnte nicht angelegt werden.');
            $written = $dir . '/' . $key;
            try {
                $bytes = gzencode($raw, 6);
                Accounts::check($bytes && fwrite($file, $bytes) === strlen($bytes), 'Archiv voll.');
            } finally {
                fclose($file);
            }
            Accounts::check(@gzdecode((string) @file_get_contents($written)) === $raw, 'Archivprüfung fehlgeschlagen.');
            $a->db->commit();
            return [$accepted, $duplicates, $rejected, count($log->inferred), false];
        } catch (\Throwable $error) {
            if ($a->db->inTransaction()) {
                $a->db->rollBack();
                if ($written) {
                    unlink($written);
                }
            }
            throw $error;
        }
    }

    /** Only fill a previously rejected, isolated hour. Never replace existing ranges. */
    private function upgrade(int $tenant, int $device, array $old, TrendLog $log, string $dir): array {
        if (count($log->inferred) !== 1 || $log->issues || !preg_match('/^[a-f0-9]{32}\.gz$/D', $old['archive_key'])) {
            return [];
        }
        $a = $this->store;
        $id = $old['id'];
        $line = $log->inferred[0];
        $series = $a->query("SELECT id FROM measurement_series WHERE tenant_id=? AND device_id=? AND boundary_key='trendlog_raw'",
            $tenant, $device)->fetchColumn();
        $issue = $a->query("SELECT issue_no FROM import_issues WHERE tenant_id=? AND device_id=? AND import_id=?
            AND issue_code='local_time' AND line_from=? AND line_to=? AND resolution IS NULL",
            $tenant, $device, $id, $line, $line + 59)->fetchColumn();
        $stamp = array_search($line, array_column($log->rows, 0), true);
        if (!$issue || !$series || $stamp === false) {
            return [];
        }
        $start = array_keys($log->rows)[$stamp];
        $first = gmdate('Y-m-d H:i:s', $start);
        $end = gmdate('Y-m-d H:i:s', $start + 3600);
        if ($a->query('SELECT 1 FROM source_ranges WHERE tenant_id=? AND device_id=? AND series_id=? AND first_utc<? AND end_utc>?',
            $tenant, $device, $series, $end, $first)->fetchColumn()) {
            return [];
        }
        $bytes = @file_get_contents($dir . '/' . $old['archive_key']);
        $original = $bytes ? @gzdecode($bytes, TrendUpload::MAX_LOG + 1) : false;
        Accounts::check($original && hash('sha256', $original, true) === $old['sha256'], 'Archivprüfung fehlgeschlagen.');
        $a->query('INSERT INTO source_ranges VALUES(?,?,?,?,?,?,?,?)', $tenant, $device, $series, $first, $end, $id, $line, $line + 59);
        $a->query("UPDATE import_issues SET issue_code='inferred_standard_time' WHERE tenant_id=? AND device_id=? AND import_id=? AND issue_no=?",
            $tenant, $device, $id, $issue);
        $a->query('UPDATE imports SET parser_version=?,accepted_rows=accepted_rows+60,rejected_rows=0 WHERE tenant_id=? AND device_id=? AND id=?',
            self::FORMAT, $tenant, $device, $id);
        $this->invalidate($tenant, $device, $series, $first, $end);
        return [60, 0, 0, 1, true];
    }

    private function index(int $tenant, int $device, int $series, int $id, TrendLog $log): void {
        $ranges = [];
        $n = 0;
        foreach ($log->rows as $stamp => [$line]) {
            if (!$n || $ranges[$n][1] !== $stamp || $ranges[$n][3] + 1 !== $line) {
                $ranges[++$n] = [$stamp, $stamp + 60, $line, $line];
            } else {
                $ranges[$n][1] += 60;
                $ranges[$n][3] = $line;
            }
        }
        foreach ($ranges as [$start, $end, $from, $to]) {
            $this->store->query('INSERT INTO source_ranges VALUES(?,?,?,?,?,?,?,?)', $tenant, $device, $series,
                gmdate('Y-m-d H:i:s', $start), gmdate('Y-m-d H:i:s', $end), $id, $from, $to);
        }
        ksort($log->issues);
        $groups = [];
        $n = 0;
        foreach ($log->issues as $line => $code) {
            if (!$n || $groups[$n][1] + 1 !== $line || $groups[$n][2] !== $code) {
                $groups[++$n] = [$line, $line, $code];
            } else {
                $groups[$n][1] = $line;
            }
        }
        foreach ($log->inferred as $line) {
            $groups[++$n] = [$line, $line + 59, 'inferred_standard_time'];
        }
        foreach ($groups as $number => [$from, $to, $code]) {
            $this->store->query('INSERT INTO import_issues(tenant_id,device_id,import_id,issue_no,line_from,line_to,issue_code)
                VALUES(?,?,?,?,?,?,?)', $tenant, $device, $id, $number, $from, $to, $code);
        }
    }

    public function suggestions(int $tenant, int $device): array {
        $rows = $this->store->query('SELECT ANY_VALUE(i.header_json) FROM imports i
            JOIN tenant_memberships m ON i.tenant_id=m.tenant_id WHERE i.tenant_id=? AND i.device_id=?
            AND m.user_id=? AND m.active AND i.parser_version IN (\'trend-1\',?) AND i.accepted_rows>0
            GROUP BY SHA2(CAST(i.header_json AS BINARY),256)', $tenant, $device, $this->actor, self::FORMAT);
        $modules = $fields = $values = [];
        while ($json = $rows->fetchColumn()) {
            foreach (json_decode($json, true) as $column) {
                $family = $column['family'];
                $name = trim($column['module']);
                $modules[$family . ' #' . $column['no'] . ' · ' . $name] = true;
                if (isset(self::MAP[$family])) {
                    $fields[self::MAP[$family]][$name] = true;
                }
            }
        }
        foreach ($fields as $key => $names) {
            ksort($names, SORT_NATURAL);
            $value = implode(', ', array_keys($names));
            if (mb_strlen($value) <= 120) {
                $values[$key] = $value;
            }
        }
        return [array_keys($modules), $values];
    }
}
