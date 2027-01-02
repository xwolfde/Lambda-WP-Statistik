<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class StatusEmanager extends Status {
    protected const INFO = 'Die elektrischen Leistungen gelten für den jeweiligen Messpunkt. Die Stromaufnahme kann mehrere Wärmepumpen umfassen. Das Vorzeichen des Smart Meters hängt von der Konfiguration ab.';
}
