<?php

declare(strict_types=1);

use Xwolf\Lambda\MeasurementAlerts;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/includes/autoload.php';

function checkAlerts(array $changes, int $minutes, array $expected): array {
    $values = ['heatpump.19'=>0,'heatpump.20'=>72,'heatpump.21'=>7,'heatpump.11'=>60,
        'heatpump.0'=>35,'heatpump.1'=>30,'heatpump.17'=>6,'emanager.1'=>2,'ambient.0'=>3,
        'circuit.0'=>30,'circuit.2'=>30,'circuit.3'=>1,'boiler.3'=>0,'boiler.0'=>44,'buffer.3'=>0];
    $columns = [];
    foreach ($values as $key => $value) {
        $columns[] = ['key'=>$key,'family'=>explode('.', $key)[0],'no'=>$key === 'emanager.1' ? 2 : 1];
    }
    $rows = [];
    for ($i = 0; $i < $minutes; $i++) {
        $change = $changes[$i] ?? [];
        unset($change['gap']);
        $values = array_replace($values, $change);
        if (!isset($changes[$i]['gap'])) {
            $rows[] = [$i * 60, ['', ...array_values($values)], $i === 0 ? $columns : null];
        }
    }
    $result = (new MeasurementAlerts(0, new DateTimeZone('UTC')))->scan($rows);
    $actual = array_column($result['events'], 'title');
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$actual,$expected], JSON_UNESCAPED_UNICODE));
    }
    return $result;
}

$below = ['circuit.0'=>25];
checkAlerts([$below], 74, []);
checkAlerts([$below], 75, ['Heizkreis 1 bleibt unter Soll']);
checkAlerts([$below,40=>['gap'=>true],41=>['gap'=>false]], 100, ['Messreihe unterbrochen']);
checkAlerts([$below,40=>['circuit.2'=>31]], 100, []);
checkAlerts([$below + ['circuit.3'=>0,'buffer.3'=>1]], 100, []);
checkAlerts([$below + ['boiler.3'=>1]], 62, ['Warmwasserspeicher erwärmt sich kaum']);
checkAlerts([$below + ['heatpump.21'=>10]], 100, []);
checkAlerts([['heatpump.19'=>4,'circuit.0'=>35],2=>['ambient.0'=>-4]], 80,
    ['Regler meldet eine Störung','Heizkreis 1 bleibt über Soll','Außentemperatur springt']);
checkAlerts([['heatpump.1'=>38,'heatpump.17'=>0]], 35, ['WP-Rücklauf wärmer als Vorlauf','Verdichter läuft ohne Wärmeabgabe']);
checkAlerts([['emanager.1'=>0]], 15, ['Strommessung zeigt null']);
checkAlerts([1=>['emanager.1'=>-300]], 61, ['Stromaufnahme ohne gültige Werte']);
checkAlerts([1=>['heatpump.21'=>10],2=>['heatpump.21'=>7],3=>['heatpump.21'=>10],4=>['heatpump.21'=>7],
    5=>['heatpump.21'=>10]], 10, ['Abtauvorgänge häufen sich']);
$cycles = [];
for ($i = 0; $i < 9; $i++) {
    $cycles[$i] = ['heatpump.11'=>($i % 2) * 55];
}
checkAlerts($cycles, 10, ['Häufige kurze Verdichterläufe']);
checkAlerts([1440=>['heatpump.17'=>4]], 1800, ['Heizarbeitszahl gesunken']);
$title = 'Heizkreis 1 bleibt unter Soll';
$strong = ['circuit.0'=>23];
foreach ([
    [[$below], 75, [2]],
    [[['circuit.2'=>32.3,'circuit.0'=>27.3]], 75, [2]],
    [[$below], 134, [2]],
    [[$below], 135, [1]],
    [[$strong], 75, [1]],
    [[$strong,74=>$below], 75, [2]],
    [[$strong,55=>$below,56=>$strong], 100, [2]],
    [[$below,75=>['circuit.2'=>30.1]], 150, [1]],
    [[$below,75=>['circuit.2'=>30.2]], 150, [2,2]],
    [[$below,75=>['heatpump.21'=>10],90=>['heatpump.21'=>7]], 165, [1]],
    [[$below,75=>['heatpump.21'=>10],91=>['heatpump.21'=>7]], 166, [2,2]],
    [[$below,75=>['boiler.3'=>1],76=>['boiler.3'=>0]], 151, [2,2]],
    [[$below,75=>['circuit.3'=>0],76=>['circuit.3'=>1]], 151, [2,2]],
    [[$below,75=>['circuit.0'=>26],76=>$below], 136, [2,2]],
] as [$changes,$length,$levels]) {
    $result = checkAlerts($changes, $length, array_fill(0, count($levels), $title));
    if (array_column($result['events'], 'severity') !== $levels) {
        throw new RuntimeException('Falsche Einstufung der Sollunterschreitung');
    }
}
$joined = checkAlerts([$below,75=>['heatpump.21'=>10],90=>['heatpump.21'=>7]], 165, [$title]);
$group = Xwolf\Lambda\Widgets\Alerts::groups($joined['events'])[0];
if (count($group['items']) !== 2 || $group['seconds'] !== 7200 || $joined['counts'] !== [0,1,0]) {
    throw new RuntimeException('Abtau- und Anlaufpausen nicht mitzählen');
}
$separate = checkAlerts([$strong,75=>['gap'=>true]], 151, [$title,$title,'Messreihe unterbrochen']);
$display = Xwolf\Lambda\Widgets\Alerts::groups($separate['events']);
if (count($display) !== 2 || $display[0]['episodes'] !== 2 || $display[0]['seconds'] !== 7200
    || $separate['counts'] !== [0,2,1] || $display[0]['items'][1]['episode'] !== 2) {
    throw new RuntimeException('Zwei Warnungen in einer Zeile, Pausen und Zähler getrennt');
}
$mixed = checkAlerts([$below,75=>['circuit.2'=>30.1],150=>['circuit.2'=>31],225=>['circuit.2'=>31.5]], 300, [$title,$title,$title]);
$display = Xwolf\Lambda\Widgets\Alerts::groups($mixed['events']);
if (count($display) !== 2 || $display[0]['severity'] !== 1 || $display[1]['severity'] !== 2
    || $display[1]['episodes'] !== 2 || $display[1]['seconds'] !== 7200) {
    throw new RuntimeException('Gleichartige Hinweise getrennt von Warnungen bündeln');
}
foreach ([
    [[$below], 75, '60–119 min'],
    [[$below], 135, '120 min'],
    [[$strong], 75, '7 K für 60 min am Stück'],
    [[$strong], 135, 'insgesamt ≥ 120 min und mindestens 7 K'],
    [[$below,135=>['circuit.2'=>32]], 210, 'insgesamt ≥ 120 min oder mindestens 7 K'],
] as [$changes,$length,$reason]) {
    $result = checkAlerts($changes, $length, $length === 210 ? [$title,$title] : [$title]);
    $rows = Xwolf\Lambda\Widgets\Alerts::groups($result['events']);
    if (count($rows) !== 1 || !str_contains($rows[0]['title'], $reason)) {
        throw new RuntimeException('Auslöser im Gruppentitel fehlt');
    }
}
$warning = ['severity'=>1,'title'=>'Heizkreis 1 bleibt unter Soll'];
$groups = Xwolf\Lambda\Widgets\Alerts::groups([
    $warning + ['from'=>0,'until'=>4560],
    $warning + ['from'=>5640,'until'=>12420],
    $warning + ['from'=>12360,'until'=>12540],
    ['title'=>'Heizkreis 2 bleibt unter Soll','severity'=>1,'from'=>13020,'until'=>13560],
    $warning + ['from'=>14100,'until'=>15000],
]);
if (count($groups) !== 3 || count($groups[0]['items']) !== 3 || $groups[0]['seconds'] !== 191 * 60) {
    throw new RuntimeException('Warnungen nach Titel, Reihenfolge und Dauer gruppieren');
}
echo "OK AlertList\n";
