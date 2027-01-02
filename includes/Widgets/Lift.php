<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class Lift extends LoadBands {
    protected const INFO = 'Kondensationstemperatur minus Verdampfungstemperatur im Kältekreis. Es zählen gültige Minuten mit laufendem Verdichter, einschließlich Abtauen und Kühlen. Die obere Grenze jeder Lastklasse ist eingeschlossen.';

    protected function measure(array $values): ?float {
        return isset($values['heatpump.5'], $values['heatpump.4'])
            ? $values['heatpump.5'] - $values['heatpump.4'] : null;
    }
}
