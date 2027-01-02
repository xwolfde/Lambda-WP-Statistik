<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Charge extends Metric {
    protected const INFO = 'Die Ladezeit zählt Minuten mit aktivem Ausgang für die Ladepumpe oder das Umschaltventil. Ein beobachteter Wechsel von aus zu an zählt als Ladestart. Daraus lässt sich der Stromverbrauch für Warmwasser allein nicht ablesen.';
    protected const CARD = ['Warmwasserladung','Ladeausgang aktiv','h','M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18 M12 7v5l4 2'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Belegte Ladestarts', $metrics['loads'], '', 0);
        $this->metricRow('Ladesignal erfasst', $metrics['chargeCoverage'], '%');
    }
}
