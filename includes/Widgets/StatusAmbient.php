<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class StatusAmbient extends Status {
    protected const INFO = 'Die Außentemperatur stammt vom Sensor der Anlage. Mittelwerte und Vorhersage stammen aus der Regelung.';
}
