<?php

declare(strict_types=1);

use Xwolf\Lambda\HourlyMetrics;
use Xwolf\Lambda\HeatingSeasons;
use Xwolf\Lambda\PlantStatus;
use Xwolf\Lambda\EnergySplit;
use Xwolf\Lambda\ElectricityTariff;
use Xwolf\Lambda\TemperatureMap;
use Xwolf\Lambda\UptimeBar;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/autoload.php';

function checkHourly(bool $ok, string $test): void {
    if (!$ok) {
        throw new RuntimeException($test);
    }
    echo "OK $test\n";
}

function testSeasons(string $pattern, string $first, int $threshold = 5): array {
    $zone = new DateTimeZone('Europe/Berlin');
    $day = new DateTimeImmutable($first, $zone);
    $hours = [];
    foreach (str_split($pattern) as $state) {
        $next = $day->modify('+1 day');
        for ($t = $day->getTimestamp(); $t < $next->getTimestamp(); $t += 3600) {
            if ($state !== '-') {
                $hours[] = ['hour_utc'=>gmdate('Y-m-d H:i:s', $t), 'circuit_target_s'=>$state === '?' ? 3540 : 3600,
                    'circuit_target_min_x100'=>0, 'circuit_target_max_x100'=>$state === '1' ? 3000 : 0];
            }
        }
        $day = $next;
    }
    return HeatingSeasons::detect($hours, $zone, $threshold);
}

checkHourly(!testSeasons('1111-1111', '2024-01-01'), 'Fehlender Tag unterbricht Beginn');
checkHourly(testSeasons('111000111', '2024-03-29', 3) === [
    '2024-04-04'=>['end'=>'2024-04-06','open'=>true],
    '2024-03-29'=>['end'=>'2024-03-31','open'=>false],
] && testSeasons('10', '2024-01-01', 1)['2024-01-01'] === ['end'=>'2024-01-01','open'=>false]
    && !testSeasons('11111', '2024-01-01', 6), 'Einstellbare Tageszahl für beide Periodengrenzen');
checkHourly(testSeasons('111110000?0000', '2024-01-01')['2024-01-01']['open'], 'Unvollständiger Tag verhindert Abschaltung');
checkHourly(testSeasons('111110000011111', '2024-03-23') === [
    '2024-04-02'=>['end'=>'2024-04-06','open'=>true],
    '2024-03-23'=>['end'=>'2024-03-27','open'=>false],
], 'Zwei Heizperioden mit 23-Stunden-Tag');
checkHourly(testSeasons('111110000100000', '2024-10-15')['2024-10-15'] === ['end'=>'2024-10-24','open'=>false],
    'Kurze Pause und 25-Stunden-Tag');

$zone = new DateTimeZone('Europe/Berlin');
$map = TemperatureMap::matrix([
    ['hour_utc'=>'2024-10-27 00:00:00','total'=>3600000,'seconds'=>3600],
    ['hour_utc'=>'2024-10-27 01:00:00','total'=>7200000,'seconds'=>1800],
], strtotime('2024-10-26 22:00 UTC'), strtotime('2024-10-27 23:00 UTC'), $zone);
checkHourly(count($map['labels']) === 1 && $map['cells'][0][2]['seconds'] === 5400
    && $map['cells'][0][2]['value'] == 20 && $map['low'] === $map['high'], 'Heatmap gewichtet die doppelte Herbststunde');
$map = TemperatureMap::matrix([
    ['hour_utc'=>'2024-03-31 00:00:00','total'=>-360000,'seconds'=>3600],
    ['hour_utc'=>'2024-03-31 01:00:00','total'=>0,'seconds'=>3600],
], strtotime('2024-03-30 23:00 UTC'), strtotime('2024-03-31 22:00 UTC'), $zone);
checkHourly($map['low'] == -1 && $map['high'] == 0 && !isset($map['cells'][0][2])
    && isset($map['cells'][0][3]), 'Heatmap trennt fehlende Stunde und Null Grad');
$modules = PlantStatus::modules([
    ['family'=>'circuit','no'=>2,'key'=>'circuit.0'],
    ['family'=>'circuit','no'=>1,'key'=>'circuit.0'],
    ['family'=>'buffer','no'=>1,'key'=>'buffer.1'],
    ['family'=>'heatpump','no'=>1,'key'=>'heatpump.21'],
], ['time','26.5','-300','-327.68','91']);
checkHourly($modules['status_circuit'][2][0][2] === '26,50 °C' && $modules['status_circuit'][1][0][2] === null
    && $modules['status_buffer'][1][0][2] === null && $modules['status_heatpump'][1][0][2] === '91',
    'Status trennt Module, Fehlwerte und unbekannte Codes');

$keys = ['heatpump.17','emanager.1','heatpump.11','heatpump.21','heatpump.19','heatpump.20',
    'boiler.3','heatpump.0','heatpump.1','ambient.0','heatpump.16','circuit.0','circuit.2',
    'buffer.0','buffer.1','boiler.0','boiler.1'];
$columns = [];
foreach ($keys as $key) {
    $family = explode('.', $key)[0];
    $columns[] = ['key'=>$key, 'family'=>$family, 'no'=>$family === 'emanager' ? 2 : 1];
}
$map = HourlyMetrics::positions($columns);
$split = new EnergySplit();
$split->header(array_merge($columns, [
    ['key'=>'buffer.3','family'=>'buffer','no'=>1],
    ['key'=>'circuit.3','family'=>'circuit','no'=>2],
]));
$idle = ['',0,0,0,3,0,0,0,20,20,-1,0,20,24,21,20,40,39];
$on = ['',6,2,75,7,0,0,1,25,22,-2,3,24,25,21,20,40,39];
foreach ([[7,1,0],[7,0,1],[10,1,1],[7,1,1],[9,0,0],[99,0,0]] as [$state,$water,$buffer]) {
    $split->add(array_replace($on, [4=>$state,7=>$water,18=>$buffer,19=>1]));
}
checkHourly(array_sum($split->modes) === 720000 && $split->modes['unknown'] === 240000
    && $split->modes['defrost'] === 120000 && $split->modes['heating'] === 120000
    && $split->modes['water'] === 120000 && $split->minutes['watts_circuit_2'] === 6,
    'Strom einmal je Minute, gleichzeitige Einzelverbraucher getrennt');
$widgetIds = array_keys(Xwolf\Lambda\DashboardViews::WIDGETS);
foreach (Xwolf\Lambda\DashboardViews::WIDGETS as $key => $title) {
    $label = Xwolf\Lambda\Widget::editorTitle($key);
    checkHourly(str_starts_with($label, $title . ' (') && str_ends_with($label, ')'), 'Darstellung ' . $key);
}
checkHourly(Xwolf\Lambda\Widget::editorTitle('ratio') === 'Arbeitszahl (Infocard)'
    && Xwolf\Lambda\Widget::editorTitle('ratioHeating') === 'Arbeitszahl Heizen (Tacho)'
    && str_ends_with(Xwolf\Lambda\Widget::editorTitle('costModes'), '(Kostenübersicht)')
    && str_ends_with(Xwolf\Lambda\Widget::editorTitle('powerModes'), '(Kreisdiagramm)'), 'Widgettypen unterscheiden');
checkHourly($widgetIds[0] === 'net' && $widgetIds[35] === 'cycleLengths'
    && $widgetIds[38] === 'installation' && count($widgetIds) === 53, 'Kennkarten erhalten bisherige Widget-IDs');
$standardRow = array_map([Xwolf\Lambda\DashboardViews::class, 'initial'], ['net','ratio','runtime','coverage']);
checkHourly($standardRow === [3,3,3,3], 'Kennkarten der Standardansicht belegen eine Zeile');
foreach (Xwolf\Lambda\DashboardViews::RATIOS as $ratio) {
    checkHourly(Xwolf\Lambda\DashboardViews::initial($ratio) === ($ratio === 'ratio' ? 3 : 4)
        && Xwolf\Lambda\DashboardViews::widths($ratio) === [3,4,6], 'Arbeitszahl Breite ' . $ratio);
}
foreach (Xwolf\Lambda\DashboardViews::TILES as $tile) {
    checkHourly(Xwolf\Lambda\DashboardViews::initial($tile) === 3
        && Xwolf\Lambda\DashboardViews::widths($tile) === [3,4,6], 'Kennkarten Breite ' . $tile);
}
$cardHeader = array_merge($columns, [['key'=>'buffer.3','family'=>'buffer','no'=>1]]);
$cardMinutes = [
    [60,array_merge($idle,[0]),$cardHeader],
    [120,array_replace($on,[7=>0,18=>1]),null],
    [180,array_replace($on,[7=>0,18=>1,1=>12,2=>1]),null],
    [240,array_replace($on,[18=>0]),null],
    [300,array_replace($on,[18=>0,1=>-300]),null],
    [360,array_replace($on,[4=>10,18=>0,1=>-3]),null],
];
$cardTotals = Xwolf\Lambda\Widgets\Report::aggregate($cardMinutes, new DateTimeZone('UTC'), null, 120)['1970-01-01'];
checkHourly($cardTotals['total']['minutes'] === 5 && $cardTotals['heating']['starts'] === 1
    && $cardTotals['heating']['paired'] / $cardTotals['heating']['input'] == 6
    && $cardTotals['water']['pairTime'] === 1 && $cardTotals['water']['input'] === 120000
    && $cardTotals['total']['paired'] === 1260000 && $cardTotals['defrost']['electric'] === 120000,
    'Kennkarten trennen Betriebsarten, Vorlaufminute, Abtauung und fehlende Messpaare');
$dailyStart = new DateTimeImmutable('2024-03-31', $zone);
$points = Xwolf\Lambda\Widgets\DailyHeating::points(['2024-03-31'=>[
    'total'=>['ambientCount'=>1380,'ambientSum'=>-1380], 'heating'=>['minutes'=>5,'pairTime'=>5,'input'=>10,'paired'=>40]]],
    $zone, $dailyStart->getTimestamp(), $dailyStart->modify('+2 days')->getTimestamp());
checkHourly($points[0]['full'] && $points[0]['az'] == 4 && $points[0]['temp'] == -1 && isset($points[0]['extreme'])
    && !$points[1]['full'] && $points[1]['az'] === null, 'Tagesdiagramm mit Zeitumstellung und Lücke');
$bandSamples = [];
foreach ([-1, 0, 9.9, 10, -300, -327.68, 201] as $i => $outside) {
    $bandSamples[] = [60 * $i, array_replace($on, [1=>4 + $i,2=>1,7=>0,10=>$outside,18=>1]), $cardHeader];
}
$bandSamples[] = [420, array_replace($on, [1=>-300,7=>0,10=>10,18=>1]), null];
$bandSamples[] = [480, array_replace($on, [7=>1,10=>10,18=>0]), null];
$bands = Xwolf\Lambda\Widgets\Report::aggregate($bandSamples, $zone, null, null, true)['1970-01-01'];
checkHourly($bands['ratioFrost']['pairTime'] === 1 && $bands['ratioMild']['pairTime'] === 2
    && $bands['ratioWarm']['pairTime'] === 1 && $bands['ratioMild']['paired'] / $bands['ratioMild']['input'] === 5.5
    && $bands['heating']['pairTime'] === 7, 'Kennkarten Heizgrenzen, ungültige Temperaturen und fehlende Messpaare');
$header = [];
foreach (['heatpump.21','boiler.3','circuit.3','heatpump.19'] as $signal) {
    $header[] = ['key'=>$signal,'family'=>explode('.', $signal)[0],'no'=>1];
}
$jan = (new DateTimeImmutable('2024-01-01', $zone))->getTimestamp();
$bar = UptimeBar::year([
    [$jan, ['',7,1,1,2], $header],
    [$jan + 86400, ['',7,0,1,0], null],
    [$jan + 172800, ['',20,0,0,0], null],
    [$jan + 259200, ['',7,0,1,0], null],
    [$jan + 259260, ['',30,0,0,0], null],
    [$jan + 259320, ['',31,0,0,0], null],
    [$jan + 259440, ['',31,0,0,0], null],
], 2024, $zone);
checkHourly(array_slice(array_column($bar['months'][1], 'kind'), 0, 5) === ['normal','heating','off','blocked','missing']
    && $bar['events'] === 2 && $bar['counts']['blocked'] === 3 && abs($bar['availability'] - 300 / 7) < 1e-8,
    'UptimeBar trennt Warmwasser, Heizbetrieb, Sperren, Stillstand und Lücken');
checkHourly(count($bar['months'][2]) === 29 && str_contains($bar['months'][3][30]['description'], '23 h')
    && str_contains($bar['months'][10][26]['description'], '25 h')
    && UptimeBar::year([], 2025, $zone)['availability'] === null, 'UptimeBar Schaltjahr, Zeitwechsel und leeres Jahr');
$prices = ElectricityTariff::settings(['dual_rate'=>'yes','day_price'=>'32,50','night_price'=>'20',
    'night_from'=>'22:15','night_until'=>'06:30']);
$tariff = new ElectricityTariff($prices, $zone);
checkHourly(!$tariff->at(strtotime('2024-01-01 21:14 UTC'))[1] && $tariff->at(strtotime('2024-01-01 21:15 UTC'))[1]
    && $tariff->at(strtotime('2024-01-02 05:29 UTC'))[1] && !$tariff->at(strtotime('2024-01-02 05:30 UTC'))[1], 'Tarifgrenzen über Mitternacht');
$window = new ElectricityTariff(['night_from'=>'02:20','night_until'=>'02:40'] + $prices, $zone);
checkHourly($window->at(strtotime('2024-10-27 00:30 UTC'))[1] && $window->at(strtotime('2024-10-27 01:30 UTC'))[1]
    && !$window->at(strtotime('2024-03-31 01:30 UTC'))[1], 'Zeitwechsel in Anlagenzeit');
$flat = new ElectricityTariff(ElectricityTariff::settings(['day_price'=>'30']), $zone);
checkHourly($flat->at(0) === ['', false], 'Einheitlicher Strompreis');
$history = new ElectricityTariff(ElectricityTariff::settings($prices + [
    'valid_from_1'=>'2024-01-02','day_price_1'=>'40',
]), $zone);
$sample = new EnergySplit();
$sample->header(array_merge($columns, [
    ['key'=>'buffer.3','family'=>'buffer','no'=>1],
    ['key'=>'circuit.3','family'=>'circuit','no'=>2],
]));
foreach (['2024-01-01 22:59 UTC','2024-01-01 23:00 UTC'] as $time) {
    $sample->add(array_replace($on, [18=>0,19=>1]), $history->at(strtotime($time)));
}
$bill = $history->costs($sample, false, []);
$parts = $history->costs($sample, true, ['watts_circuit_2'=>1000]);
checkHourly(count($bill['rates']) === 2 && abs($bill['euros'] - 0.02) < 1e-9
    && abs($bill['items']['water'] - 0.02) < 1e-9 && abs($parts['items']['watts_circuit_2'] - 0.01) < 1e-9,
    'Tarifwechsel um lokale Mitternacht im Nachtfenster für WP und Komponenten');
$dated = new ElectricityTariff(['valid_from'=>'2024-01-02','day_price'=>'40'], $zone);
$sample->add(array_replace($on, [18=>0,19=>1]), $dated->at(0));
checkHourly(abs($history->costs($sample, false, [])['missing'] - 1 / 30) < 1e-9,
    'Fehlender Preis vor dem ersten Tarif bleibt separat');
$calc = new HourlyMetrics();
$calc->add(3480, $idle, $map);
$calc->add(3540, $on, $map);
$calc->add(3600, $on, $map);
$calc->add(3660, array_replace($on, [1=>-3, 2=>1, 4=>10, 5=>3, 6=>42, 8=>-327.68]), $map);
$calc->add(3720, array_replace($idle, [1=>2, 2=>-1, 5=>3, 6=>43]), $map);
$calc->add(3780, array_replace($idle, [1=>-300, 2=>1, 4=>99]), $map);
$calc->add(3900, $on, $map);
$calc->add(3960, $on, $map, HourlyMetrics::CONFLICT);
$calc->finish();
[$a, $b] = $calc->hours;
checkHourly($a['compressor_starts'] === 1 && $b['compressor_starts'] === 0 && $b['compressor_on_s'] === 180
    && $b['observed_s'] === 300 && ($b['quality_flags'] & 39) === 39, 'Stundengrenze, Lücke und Konflikt');
checkHourly($b['heat_positive_ws'] === 840000 && $b['heat_negative_ws'] === -180000
    && $b['electric_ws'] === 360000 && $b['paired_heat_ws'] === 540000 && $b['paired_electric_ws'] === 300000
    && $b['paired_s'] === 180 && $b['heat_s'] === 240 && $b['electric_s'] === 240, 'Getrennte und gemeinsame Energiebilanzen');
checkHourly($b['flow_s'] === 240 && $b['return_s'] === 300 && $b['spread_s'] === 240
    && $b['spread_sum_x100s'] === 36000 && $b['ambient_min_x100'] === -200 && $b['ambient_max_x100'] === -100
    && $b['circuit_error_s'] === 0 && $b['circuit_error_min_x100'] === null, 'Wertepaare, Extremwerte und fehlende Anforderung');
checkHourly($b['state_valid_s'] === 240 && $b['defrost_s'] === 60 && $b['alarm_starts'] === 1
    && $b['alarm_s'] === 120 && $b['dhw_starts'] === 0, 'Unbekannter Zustand, Alarm und Ladeausgang');
$events = array_count_values(array_column($calc->events, 'event_type'));
checkHourly($events['error_number'] === 2 && $events['alarm'] === 1 && $events['compressor'] === 2,
    'Fehlernummern und Phasen getrennt');

$start = strtotime('2024-01-01 22:59 UTC');
$minutes = [[$start,$idle,$columns],[$start + 60,$on,null],[$start + 120,$on,null],[$start + 240,$on,null]];
$ops = (new Xwolf\Lambda\Widgets\Operations())->collect($minutes, $start + 60, $start + 300, 60);
$run = $ops['heatpump.11:1'];
checkHourly($run['starts'] === 1 && count($run['phases']) === 2 && $run['phases'][0]['peak'] === 75.0
    && !$run['phases'][1]['known'], 'Betriebszeiten mit Vorlaufminute und Lücke');
$days = Xwolf\Lambda\Widgets\Report::aggregate($minutes, new DateTimeZone('Europe/Berlin'), $flat);
$day = $days['2024-01-02']['total'];
checkHourly(count($days) === 2 && $day['starts'] === 1 && $day['input'] === 360000
    && $day['paired'] === 1080000 && abs($day['cost'] - 0.03) < 1e-8, 'Tageswechsel, Kosten und Arbeitszahl');
$columns[] = ['key'=>'heatpump.17','family'=>'heatpump','no'=>2];
checkHourly(HourlyMetrics::positions($columns)['electric'] === null, 'Keine gemeinsame Aufnahme mehreren Pumpen zuordnen');

$header = [];
foreach (['heatpump.11','heatpump.2','heatpump.3','heatpump.4','heatpump.5','heatpump.8','heatpump.21','ambient.0'] as $name) {
    $header[] = ['key'=>$name,'no'=>1];
}
$cards = [];
foreach (Xwolf\Lambda\Widgets\Diagnostics::TYPES as $key => $class) {
    $cards[$key] = new $class();
}
Xwolf\Lambda\Widgets\Diagnostics::collect([
    [0,['',0,1,1,1,1,1,7,0],$header],
    [60,['',20,8,2,-5,35,70,10,-1],null],
    [120,['',21,2,4,-300,35,80,10,5],null],
    [180,['',0,9,1,2,3,4,7,0],null],
    [240,['',100,1,-327.68,0,45,75,10,0],null],
    [360,['',100,1,0,0,45,75,7,0],null],
    [420,['',0,1,0,0,45,75,7,0],null],
], 60, 420, $cards);
checkHourly($cards['sourceDelta']->rows[20]['sum'] === 6.0 && $cards['sourceDelta']->rows[40]['sum'] === -2.0
    && $cards['sourceDelta']->rows[100]['count'] === 1 && !isset($cards['lift']->rows[40])
    && $cards['lift']->rows[20]['sum'] === 40.0 && $cards['hotGas']->rows[100]['count'] === 2, 'Diagnose nach Last und gültigen Wertepaaren');
checkHourly(count($cards['defrostClimate']->rows) === 1 && $cards['defrostClimate']->rows[-5]['sum'] === 2.0
    && $cards['cycleLengths']->rows[0]['sum'] === 2.0 && $cards['cycleLengths']->rows[6]['sum'] === 1.0,
    'Diagnose mit Temperaturklasse am Start und unterbrochenen Phasen');

$source = new Xwolf\Lambda\Widgets\SourceDelta();
Xwolf\Lambda\Widgets\Diagnostics::collect([[60,['',20,8,-327.68,-5,35,70,7,-1],$header]], 60, 120, [$source]);
checkHourly(!$source->rows && str_contains($source->emptyHint(), 'heatpump.3'), 'Diagnose fehlender Quellenaustritt');

checkHourly(array_map([Xwolf\Lambda\Widgets\Heatmap::class, 'shade'], [-30,-20.01,-20,0,10,30,40,40.01,80])
    === [0,0,1,21,31,51,61,62,62], 'Heatmap mit festen Temperaturgrenzen');
