<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Ratio extends Metric {
    protected const INFO = 'Die Arbeitszahl zeigt, wie viel Wärme die Wärmepumpe pro Kilowattstunde Strom liefert. Bei 12 kWh Nettowärme und 3 kWh Strom beträgt sie 4. Es zählen nur Minuten, in denen beide Messwerte vorliegen. Ist die Stromsumme null oder fehlt sie, lässt sich die Arbeitszahl nicht berechnen.';
    protected const CARD = ['Arbeitszahl', 'Verhältnis Wärme zu Strom', '', 'M5 19 19 5 M6 4a2 2 0 1 0 0 4 2 2 0 1 0 0-4 M18 16a2 2 0 1 0 0 4 2 2 0 1 0 0-4'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Wärme', $metrics['pairedHeat'], 'kWh');
        $this->metricRow('Strom', $metrics['pairedPower'], 'kWh');
        $this->metricRow('Gemeinsam erfasst', $metrics['pairedCoverage'], '%');
    }
}
