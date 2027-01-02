<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Water extends Metric {
    protected const INFO = 'Die Mittelwerte der oberen und unteren Speicherfühler werden getrennt aus den gültigen Messzeiten berechnet. Die Temperaturen geben keine Auskunft über die entnommene Wassermenge.';
    protected const CARD = ['Warmwasserspeicher','Mittlere Temperatur oben','°C','M12 2Q4 12 4 15a8 7 0 0 0 16 0Q20 12 12 2Z'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Mittelwert unten', $metrics['bottom'], '°C');
        $this->metricRow('Oben erfasst', $metrics['topTime'] / 3600, 'h');
    }
}
