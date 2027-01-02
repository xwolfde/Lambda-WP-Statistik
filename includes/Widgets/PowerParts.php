<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class PowerParts extends EnergyChart {
    protected const INFO = 'Die Schätzung multipliziert die erfasste Laufzeit mit der unter Anlagen hinterlegten mittleren elektrischen Leistung. Ein positives Rating zählt als Betriebsminute. Gleichzeitige Verbraucher werden einzeln berücksichtigt. Prüfe, ob Ausgänge denselben Verbraucher schalten. Die aktuellen Leistungsangaben gelten rückwirkend für den gesamten Zeitraum. Die Summe kann von der WP-Stromaufnahme abweichen. Beide Diagramme dürfen nicht addiert werden.';
}
