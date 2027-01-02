<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function foldFixture(): string {
    $header = 'TimeIndex';
    foreach (['ambient.1','heatpump.0','heatpump.8','heatpump.17','heatpump.21'] as $key) {
        $header .= ';Test::Wert [key:"' . $key . '", no:1]';
    }
    $header .= ';Test::Rücklauf [key:"circuit.1", no:2]';
    $log = $header . "\n01:59 27.10.2024;10;20;15;0;3;21\n";
    for ($i = 0; $i < 60; $i++) {
        $log .= sprintf("02:%02d 27.10.2024;11;25;40;4;7;%d\n", $i, $i < 30 ? 21 : 23);
    }
    return $log . "03:00 27.10.2024;11;25;40;4;7;23\n";
}
