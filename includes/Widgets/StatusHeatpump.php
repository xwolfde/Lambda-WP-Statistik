<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class StatusHeatpump extends Status {
    protected const INFO = 'Der WP-Status zeigt den Ablauf der Wärmepumpe. „Regelung“ allein unterscheidet Heizen und Warmwasserbereitung nicht. Der COP ist der im Log gemeldete Momentanwert.';
}
