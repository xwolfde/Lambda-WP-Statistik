<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Spread extends Extremes {
    protected const INFO = 'Die Spreizung zeigt, wie stark sich das Wasser in der Wärmepumpe erwärmt oder abkühlt. Für jede Minute mit beiden Messwerten wird der Rücklauf vom Vorlauf abgezogen. Auch Stillstand, Warmwasserbereitung und Abtauen zählen. Negative Werte bedeuten einen wärmeren Rücklauf.';
    protected const CARD = ['Temperaturspreizung','Vorlauf minus Rücklauf im Mittel','K','M6 20V4m-4 4 4-4 4 4M18 4v16m-4-4 4 4 4-4'];
}
