<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class CostParts extends EnergyChart {
    protected const INFO = 'Jede gültige Betriebsminute wird mit der hinterlegten mittleren Leistung und dem jeweils geltenden Strompreis bewertet. Die aktuelle Leistung gilt auch für frühere Zeiträume, der Strompreis folgt der Tarifhistorie. Die Schätzung kann Verbraucher der WP-Stromaufnahme enthalten. Beide Kostenwidgets dürfen daher nicht addiert werden.';
}
