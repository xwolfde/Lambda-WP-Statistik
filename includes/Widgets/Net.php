<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Net extends Metric {
    protected const INFO = 'Die Nettowärme ist die abgegebene Wärme abzüglich der Wärme, die die Wärmepumpe dem Heizsystem wieder entzieht, etwa beim Abtauen. „WP-Strom“ ist die aus der gemeldeten elektrischen Leistung berechnete Strommenge.';
    protected const CARD = ['Energie', 'Nettowärme', 'kWh', 'M13 2 4 14h7l-1 8 10-13h-8z'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Bruttowärme', $metrics['gross'], 'kWh');
        $this->metricRow('Negativanteil', $metrics['loss'], 'kWh');
        $this->metricRow('WP-Strom', $metrics['power'], 'kWh');
    }
}
