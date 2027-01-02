<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Buffer extends Metric {
    protected const INFO = 'Die Karte zeigt die mittleren Temperaturen oben und unten im Heizwasserpuffer. Beide Fühler werden getrennt nach ihrer gültigen Messzeit gewichtet. Die angezeigten Stunden helfen, Lücken zu erkennen.';
    protected const CARD = ['Puffertemperaturen','Mittlere Temperatur oben','°C','M5 5a7 3 0 0 0 14 0 7 3 0 0 0-14 0v14a7 3 0 0 0 14 0V5M5 12h14'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Mittelwert unten', $metrics['lower'], '°C');
        $this->metricRow('Oben erfasst', $metrics['bufferTime'] / 3600, 'h');
        $this->metricRow('Unten erfasst', $metrics['lowerTime'] / 3600, 'h');
    }
}
