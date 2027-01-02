<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

final class TrendLog {
    public array $columns = [];
    public array $rows = [];
    public array $issues = [];
    public array $inferred = [];
    public int $total = 0;
    private array $folds = [];

    /** Validate every uploaded member before permitting any archive writes. */
    public static function checkUpload(string $raw): void {
        [$lines, $columns] = self::split($raw);
        Accounts::check($lines, 'Messzeilen fehlen.');
        foreach ($lines as $line) {
            $count = substr_count($line, ';');
            Accounts::check(strlen($line) <= 32768 && ($count === count($columns)
                || ($count === count($columns) + 1 && str_ends_with(rtrim($line), ';')))
                && preg_match('~^"?\d\d:\d\d \d\d\.\d\d\.\d{4}"?(?:;[ \t]*+(?:"[+-]?\d++(?:\.\d++)?"|[+-]?\d++(?:\.\d++)?)[ \t]*+)++;?[ \t]*\r?$~D', $line),
                'Ungültiges Trendlog. Nur Zeitstempel und numerische Messwerte sind zulässig.');
        }
    }

    private static function split(string $raw): array {
        Accounts::check(!str_contains($raw, "\0") && substr_count($raw, "\n") <= 5001, 'Ungültiges Tageslog.');
        $lines = explode("\n", rtrim($raw, "\r\n"));
        $header = preg_replace('/^\xEF\xBB\xBF/', '', array_shift($lines));
        Accounts::check(strlen($header) <= 65536 && substr_count($header, ';') <= 257, 'Kopfzeile zu lang.');
        if (!mb_check_encoding($header, 'UTF-8')) {
            $header = mb_convert_encoding($header, 'UTF-8', 'Windows-1252');
        }
        Accounts::check(preg_match('~\A[\p{L}\p{N}\p{M} .,:;"_\[\]()/+%°²³µ#&\t=-]+\r?\z~u', $header),
            'Unzulässige Zeichen in der Kopfzeile.');
        $fields = array_map('trim', str_getcsv($header, ';', '"', ''));
        Accounts::check(array_shift($fields) === 'TimeIndex', 'TimeIndex fehlt.');
        if (end($fields) === '') {
            array_pop($fields);
        }
        $known = false;
        $order = [];
        foreach ($fields as $index => $field) {
            Accounts::check(preg_match('~^([^:\p{C}]{1,120})::(.{1,240}?)\s*\[key:\s*"([a-zA-Z0-9_]{1,48}\.\d{1,8})",\s*no:\s*(\d{1,5})\]$~u', $field, $m),
                'Unbekanntes Spaltenformat.');
            [, $module, $label, $key, $no] = $m;
            $id = $key . ':' . (int) $no;
            Accounts::check(!isset($order[$id]), 'Doppelte Spaltenkennung.');
            $order[$id] = $index;
            $family = explode('.', $key)[0];
            $known = $known || in_array($family, ['ambient','heatpump','circuit','boiler','buffer','emanager'], true);
            $columns[] = compact('module','label','key','no','family');
        }
        Accounts::check($known && count($fields) <= 256, 'Keine unterstützte Lambda-Kopfzeile.');
        ksort($order);
        return [$lines, $columns, $order];
    }

    public function __construct(string $raw, private DateTimeZone $zone) {
        [$lines, $this->columns, $order] = self::split($raw);
        $pending = [];
        $prefix = implode(';', array_keys($order)) . '|';
        foreach ($lines as $offset => $line) {
            $number = $offset + 2;
            $this->total++;
            if (strlen($line) > 32768 || substr_count($line, ';') > count($order) + 1) {
                $this->issues[$number] = 'width';
                continue;
            }
            $values = str_contains($line, '"') ? str_getcsv($line, ';', '"', '') : explode(';', $line);
            $local = trim((string) array_shift($values));
            if (count($values) === count($order) + 1 && trim(end($values)) === '') {
                array_pop($values);
            }
            $date = DateTimeImmutable::createFromFormat('!H:i d.m.Y', $local, $zone);
            if (!$date || $date->format('H:i d.m.Y') !== $local || (int) $date->format('Y') < 1970
                || (int) $date->format('Y') > 9998) {
                $this->issues[$number] = 'local_time';
                continue;
            }
            if (count($values) !== count($order)) {
                $this->issues[$number] = 'width';
                continue;
            }
            $sorted = [];
            foreach ($order as $position) {
                $value = trim((string) $values[$position]);
                if (!preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $value)) {
                    $this->issues[$number] = 'value';
                    continue 2;
                }
                $sorted[] = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
            }
            $stamp = $date->getTimestamp();
            $digest = hash('sha256', $prefix . implode(';', $sorted), true);
            $transition = $this->transition($date);
            if ($transition !== null) {
                $this->issues[$number] = 'local_time';
                $pending[$transition][] = [$number, $digest, $local];
            } elseif (isset($this->rows[$stamp])) {
                $this->issues[$number] = $this->rows[$stamp][1] === $digest ? 'duplicate' : 'conflict';
            } else {
                $this->rows[$stamp] = [$number, $digest];
            }
        }
        foreach ($pending as $transition => $hour) {
            $this->resolveHour($transition, $hour, $lines, $order);
        }
        Accounts::check($this->rows, 'Keine gültige Messzeile gefunden.');
        ksort($this->rows);
    }

    /** Infer the later occurrence only for a complete, single block with a gap at its start. */
    private function resolveHour(int $transition, array $hour, array $lines, array $order): void {
        $first = $hour[0][0];
        if (count($hour) !== 60 || ($this->rows[$transition - 3660][0] ?? null) !== $first - 1
            || ($this->rows[$transition + 3600][0] ?? null) !== $first + 60) {
            return;
        }
        foreach ($hour as $i => [$line, , $local]) {
            $expected = (new DateTimeImmutable('@' . ($transition + 60 * $i)))->setTimezone($this->zone);
            if ($line !== $first + $i || $expected->format('H:i d.m.Y') !== $local) {
                return;
            }
        }
        $samples = [];
        foreach ([-1, 0, 59, 60] as $offset) {
            $values = str_getcsv($lines[$first + $offset - 2], ';', '"', '');
            $sample = [];
            foreach (['ambient.1:1','heatpump.0:1','heatpump.8:1','heatpump.17:1','heatpump.21:1'] as $key) {
                if (!isset($order[$key])) {
                    return;
                }
                $value = (float) $values[1 + $order[$key]];
                if (!is_finite($value) || $value < -60 || $value > 180) {
                    return;
                }
                $sample[] = $value;
            }
            $samples[] = $sample;
        }
        // Outdoor mean, flow, discharge gas, heating power and operating status.
        foreach ([0.199, 1, 10, 2, 1] as $i => $minimum) {
            if (abs($samples[0][$i] - $samples[1][$i]) < $minimum
                || abs($samples[2][$i] - $samples[3][$i]) > [0.101, 0.3, 1, 0.5, 0][$i]) {
                return;
            }
        }
        foreach ($hour as $i => [$line, $digest]) {
            unset($this->issues[$line]);
            $this->rows[$transition + 60 * $i] = [$line, $digest];
        }
        $this->inferred[] = $first;
    }

    private function transition(DateTimeImmutable $date): ?int {
        $year = $date->format('Y');
        if (!isset($this->folds[$year])) {
            $this->folds[$year] = [];
            $start = gmmktime(0, 0, 0, 1, 1, (int) $year);
            $previous = null;
            foreach ($this->zone->getTransitions($start - 172800, $start + 368 * 86400) ?: [] as $change) {
                $delta = ($previous ?? $change['offset']) - $change['offset'];
                if ($delta > 0) {
                    $this->folds[$year][] = [$change['ts'] - $delta, $change['ts'] + $delta, $change['ts']];
                }
                $previous = $change['offset'];
            }
        }
        foreach ($this->folds[$year] as [$start, $end, $transition]) {
            if ($date->getTimestamp() >= $start && $date->getTimestamp() < $end) {
                return $transition;
            }
        }
        return null;
    }
}
