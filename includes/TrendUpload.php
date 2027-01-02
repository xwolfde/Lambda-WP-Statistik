<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use ZipArchive;

final class TrendUpload {
    public const MAX_LOG = 4194304;

    /** Read bounded members by index. Never extract paths supplied by the client. */
    public static function logs(array $file, ?array &$companion = null): \Generator {
        $companion = null;
        Accounts::check(HttpGuard::upload($file, 67108864),
            'Upload fehlgeschlagen. Bitte Datei und PHP-Größenlimits prüfen.');
        $path = $file['tmp_name'];
        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($type === 'log') {
            Accounts::check($file['size'] <= self::MAX_LOG, 'Eine Logdatei darf höchstens 4 MiB groß sein.');
            $raw = file_get_contents($path);
            Accounts::check(is_string($raw), 'Datei konnte nicht gelesen werden.');
            TrendLog::checkUpload($raw);
            yield 1 => $raw;
            return;
        }
        Accounts::check($type === 'zip' && $file['size'] <= 67108864, 'Bitte eine .log oder ein ZIP bis 64 MiB wählen.');
        Accounts::check(class_exists(ZipArchive::class), 'Die PHP-Erweiterung zip fehlt.');
        $zip = new ZipArchive();
        Accounts::check(file_get_contents($path, false, null, 0, 4) === "PK\x03\x04"
            && $zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true, 'Ungültiges ZIP.');
        try {
            Accounts::check($zip->numFiles <= 1024, 'ZIP enthält mehr als 1024 Einträge.');
            $logs = [];
            $settings = [];
            $seen = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', $stat['name'] ?? '');
                $total += $stat['size'] ?? 0;
                $directory = str_ends_with($name, '/');
                $normalized = strtolower(rtrim($name, '/'));
                Accounts::check($name !== '' && !preg_match('~(?:^|/)(?:\.{1,2}|[. ]+)(?:/|$)|^/|//|[:\x00-\x1f]~', $name)
                    && !isset($seen[$normalized]) && !$stat['encryption_method']
                    && in_array($stat['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                    && $zip->getExternalAttributesIndex($i, $os, $attr)
                    && ($os !== ZipArchive::OPSYS_UNIX || in_array(($attr >> 16) & 0170000,
                        [0, $directory ? 0040000 : 0100000], true)),
                    'Unsicherer oder verschlüsselter ZIP-Eintrag.');
                $seen[$normalized] = true;
                Accounts::check($stat['size'] <= self::MAX_LOG && $total <= 536870912,
                    'ZIP überschreitet 4 MiB pro Datei oder 512 MiB insgesamt.');
                if ($directory) {
                    Accounts::check($stat['size'] === 0, 'ZIP-Ordner enthält unerwartete Daten.');
                    continue;
                }
                if (basename($normalized) === 'oszisettings.csv') {
                    $settings[$i] = $stat;
                    continue;
                }
                Accounts::check(preg_match('~(?:^|/)[^./][^/]*\.log$~iD', $name), 'Neben .log-Dateien ist nur oszisettings.csv zulässig.');
                $logs[$i] = $stat;
            }
            Accounts::check($logs, 'Keine .log im ZIP gefunden.');
            foreach ($logs as $i => $stat) {
                try {
                    TrendLog::checkUpload(self::read($zip, $i, $stat));
                } catch (\DomainException $error) {
                    throw new \DomainException('ZIP-Eintrag ' . ($i + 1) . ': ' . $error->getMessage());
                }
            }
            if ($settings) {
                try {
                    Accounts::check(count($settings) === 1, 'Mehrere Kurvendateien im ZIP. Bitte eine davon einzeln hochladen.');
                    $index = array_key_first($settings);
                    Accounts::check($settings[$index]['size'] <= OsziSettings::MAX_BYTES, 'Die Kurvendatei überschreitet 64 KiB.');
                    $companion = ['slots'=>OsziSettings::parse(self::read($zip, $index, $settings[$index]))];
                } catch (\DomainException $error) {
                    $companion = ['error'=>$error->getMessage()];
                }
            }
            foreach ($logs as $i => $stat) {
                yield $i + 1 => self::read($zip, $i, $stat);
            }
        } finally {
            $zip->close();
        }
    }

    private static function read(ZipArchive $zip, int $index, array $stat): string {
        $data = $zip->getFromIndex($index, $stat['size'] + 1);
        Accounts::check(is_string($data) && strlen($data) === $stat['size'] && crc32($data) === $stat['crc'],
            'Beschädigter ZIP-Eintrag.');
        return $data;
    }
}
