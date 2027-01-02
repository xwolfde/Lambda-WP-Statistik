<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Load extends Extremes {
    protected const INFO = 'Die Verdichterlast beschreibt die Modulation während des Betriebs. Nur gültige Werte über null Prozent zählen. Stillstandszeiten senken den Mittelwert daher nicht. Die Modulation ist keine elektrische Leistungsangabe.';
    protected const CARD = ['Verdichterlast','Mittlere Modulation im Betrieb','%','M3 19V9m6 10V4m6 15V7m6 12V2'];
}
