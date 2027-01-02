<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Outdoor extends Extremes {
    protected const INFO = 'Die Karte zeigt das zeitgewichtete Mittel sowie den kältesten und wärmsten Messwert des Außensensors. Vorhersagen und die gleitenden Mittelwerte der Regelung fließen nicht ein.';
    protected const CARD = ['Außentemperatur','Mittelwert','°C','M9 13V5a3 3 0 0 1 6 0v8a5 5 0 1 1-6 0ZM12 8v10'];
}
