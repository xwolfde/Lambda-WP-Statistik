<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Portable settings for a single heat pump. Identity and ownership stay local. */
final class InstallationTransfer {
    private const FORMAT = 'xls-installation';
    private const LIMIT = 262144;

    public function __construct(private Installations $registry) {
    }

    public function export(string $tenant, string $plant, string $device, string $format): string {
        Accounts::check(in_array($format, ['csv','json'], true), 'Unbekanntes Exportformat.');
        $allowed = false;
        foreach ($this->registry->memberships() as $member) {
            if ((string) $member['id'] === $tenant && $member['role_key'] === 'admin') {
                $allowed = true;
                break;
            }
        }
        Accounts::check($allowed, 'Keine Berechtigung für diesen Anlagenexport.');
        $data = $this->registry->overview()[$tenant][$plant]['devices'][$device] ?? null;
        Accounts::check($data, 'Anlage oder Wärmepumpe nicht gefunden.');
        $settings = array_intersect_key($data, Installations::FIELDS)
            + ElectricityTariff::settings($data) + array_intersect_key($data, Installations::savedPowerLabels($data));
        $bytes = $format === 'csv' ? self::csv($settings) : json_encode([
            'format'=>self::FORMAT, 'version'=>1, 'settings'=>$settings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        Accounts::check(strlen($bytes) <= self::LIMIT, 'Die Anlage überschreitet die maximale Exportgröße von 256 KiB.');
        return $bytes;
    }

    private static function csv(array $settings): string {
        $csv = "\xEF\xBB\xBFFeld;Wert\r\nformat;" . self::FORMAT . "\r\nversion;1\r\n";
        foreach ($settings as $key => $value) {
            // Escape spreadsheet formulas and double literal leading apostrophes reversibly.
            if (preg_match("/^(?:'|\\s*[=+@-])/u", $value)) {
                $value = "'" . $value;
            }
            $csv .= $key . ';"' . str_replace('"', '""', $value) . "\"\r\n";
        }
        return $csv;
    }

    private static function readCsv(string $text, string $message): array {
        $lines = preg_split('/\r\n|\n|\r/', rtrim($text, "\r\n"));
        Accounts::check(str_getcsv(array_shift($lines), ';', '"', '') === ['Feld','Wert'], $message);
        $fields = [];
        foreach ($lines as $line) {
            // Installation fields never contain line breaks. Reject broken quotes and extra columns.
            Accounts::check(preg_match('/^(?:[a-z][a-z0-9_]*|"[a-z][a-z0-9_]*");(?:"(?:[^"]|"")*"|[^";]*)$/D', $line), $message);
            [$key, $value] = str_getcsv($line, ';', '"', '');
            Accounts::check(!isset($fields[$key]), 'Doppeltes Feld im CSV-Anlagenexport.');
            if (str_starts_with($value, "'") && preg_match("/^(?:'|\\s*[=+@-])/u", substr($value, 1))) {
                $value = substr($value, 1);
            }
            $fields[$key] = $value;
        }
        Accounts::check(($fields['format'] ?? '') === self::FORMAT && ($fields['version'] ?? '') === '1', $message);
        unset($fields['format'], $fields['version']);
        return ['format'=>self::FORMAT, 'version'=>1, 'settings'=>$fields];
    }

    public function import(string $tenant, ?array $file): int {
        Accounts::check(HttpGuard::upload($file, self::LIMIT), 'Bitte einen CSV- oder JSON-Anlagenexport bis 256 KiB auswählen.');
        $message = 'Ungültiger Anlagenexport oder nicht unterstützte Version.';
        $text = (string) file_get_contents($file['tmp_name']);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        Accounts::check(mb_check_encoding($text, 'UTF-8'), 'Bitte den Anlagenexport als UTF-8 speichern.');
        $document = str_starts_with(ltrim($text), '{') ? json_decode($text, true, 6) : self::readCsv($text, $message);
        Accounts::check(is_array($document) && count($document) === 3 && ($document['format'] ?? '') === self::FORMAT
            && ($document['version'] ?? null) === 1 && is_array($document['settings'] ?? null), $message);
        $settings = $document['settings'];
        foreach ($settings as $key => $value) {
            Accounts::check(is_string($key) && is_string($value) && strlen($key) <= 64 && mb_strlen($value) <= 120, $message);
        }
        $allowed = Installations::FIELDS + Installations::savedPowerLabels($settings) + ElectricityTariff::settings($settings);
        Accounts::check(!array_diff_key($settings, $allowed), $message);
        return $this->registry->save(['tenant'=>$tenant,'installation'=>'0','device'=>'0','revision'=>'0'] + $settings, 'import');
    }
}
