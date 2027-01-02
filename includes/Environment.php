<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use RuntimeException;

/** Read single-line values literally, without shell expansion or global mutations. */
final class Environment {
    public static function read(string $path, array $defaults): array {
        $values = $defaults;
        if (is_file($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES);
            if ($lines === false) {
                throw new RuntimeException('Konfigurationsdatei nicht lesbar.');
            }
            foreach ($lines as $number => $line) {
                if ($number === 0 && str_starts_with($line, "\xEF\xBB\xBF")) {
                    $line = substr($line, 3);
                }
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/D', $line, $match)) {
                    throw new RuntimeException('Ungültige Konfigurationszeile ' . ($number + 1));
                }
                $key = $match[1];
                if (!array_key_exists($key, $defaults)) {
                    continue;
                }
                $values[$key] = self::parseValue($match[2]);
            }
        }

        foreach (array_keys($defaults) as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $values[$key] = $value;
            }
        }
        return $values;
    }

    private static function parseValue(#[\SensitiveParameter] string $value): string {
        if ($value === '') {
            return '';
        }
        $quote = $value[0];
        if ($quote !== '"' && $quote !== "'") {
            return preg_replace('/\s+#.*$/', '', $value);
        }
        $end = strrpos($value, $quote);
        if (!$end || !preg_match('/^\s*(?:#.*)?$/D', substr($value, $end + 1))) {
            throw new RuntimeException('Ungültige Anführungszeichen in der Konfiguration.');
        }
        return substr($value, 1, $end - 1);
    }
}
