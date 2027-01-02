<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class HotGas extends LoadBands {
    protected const INFO = 'Die Heißgastemperatur wird nach der zeitgleichen Verdichtermodulation gruppiert. Es zählen gültige Minuten mit laufendem Verdichter, einschließlich Abtauen und Kühlen. Die obere Grenze jeder Lastklasse ist eingeschlossen.';
    protected const UNIT = '°C';

    protected function measure(array $values): ?float {
        return $values['heatpump.8'];
    }
}
