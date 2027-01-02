<?php

declare(strict_types=1);

use Xwolf\Lambda\TrendLog;
use Xwolf\Lambda\OsziSettings;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/autoload.php';

$zone = new DateTimeZone('Europe/Berlin');
$a = 'Heizkreis::Vorlauf [key:"circuit.0", no:1]';
$b = 'Heizkreis::Vorlauf [key:"circuit.0", no:2]';
$raw = "TimeIndex;$a;$b;\n01:59 27.10.2024;-300;0;\n02:10 27.10.2024;1;2;\n"
    . "02:10 31.03.2024;1;2;\n03:00 27.10.2024;1\n03:01 27.10.2024;x;2;\n03:02 27.10.2024;1;\n";
$log = new TrendLog($raw, $zone);
$other = new TrendLog("\xEF\xBB\xBFTimeIndex;$b;$a\n01:59 27.10.2024;0.0;-300.00", $zone);
if ($log->rows !== $other->rows || $log->issues !== [3=>'local_time',4=>'local_time',5=>'width',6=>'value',7=>'value']) {
    throw new RuntimeException('Spaltenreihenfolge, Modulnummer, Zeitumstellung oder Zeilenprüfung');
}
echo "OK Zeitumstellung, Spalten und Zeilenprüfung\n";
require __DIR__ . '/fold-fixture.php';
$raw = foldFixture();
$log = new TrendLog($raw, $zone);
if ($log->inferred !== [3] || count($log->rows) !== 62 || !isset($log->rows[strtotime('2024-10-27 01:00 UTC')])
    || isset($log->rows[strtotime('2024-10-27 00:00 UTC')])) {
    throw new RuntimeException('Falscher UTC-Bezug');
}
foreach ([str_replace('10;20;15;0;3', '11;25;40;4;7', $raw), str_replace('02:35', '02:34', $raw),
    str_replace('03:00 27.10.2024;11', '03:00 27.10.2024;14', $raw)] as $unclear) {
    $log = new TrendLog($unclear, $zone);
    if ($log->inferred || count($log->issues) !== 60) {
        throw new RuntimeException('Unsichere Stunde übernommen');
    }
}
echo "OK Winterzeit und unklare Fälle\n";

$csv = "Color:;Name:;ID:\r\n65535;Wärmepumpe.Test.Vorlauf;0\r\n-1;;0\r\n31;General.Ambient.Mw. 1h;0\r\n";
$slots = OsziSettings::parse(mb_convert_encoding($csv, 'Windows-1252', 'UTF-8') . "\0\xFF");
if ($slots !== OsziSettings::parse("\xEF\xBB\xBF" . str_replace("\r", '', $csv))
    || $slots[2]['name'] !== '' || $slots[1]['color'] !== 65535 || $slots[3]['name'] !== 'General.Ambient.Mw. 1h') {
    throw new RuntimeException('Kurvenplätze oder Zeichensatz');
}
foreach (["bad", $csv . "1;X\0", $csv . "1;<script>;0", $csv . str_repeat("-1;;0\n", 8),
    str_repeat('x', OsziSettings::MAX_BYTES + 1)] as $invalid) {
    try {
        OsziSettings::parse($invalid);
        throw new RuntimeException('Ungültige Kurvendatei akzeptiert');
    } catch (DomainException $error) {
        continue;
    }
}
echo "OK Kurvendatei, Zeichensatz, Binärrest und Grenzen\n";
