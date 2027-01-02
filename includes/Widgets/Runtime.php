<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Runtime extends Metric {
    protected const INFO = 'Die Laufzeit zählt Minuten mit positiver Verdichtermodulation. Der Laufzeitanteil bezieht sich auf die Zeit mit gültigem Verdichterstatus. Ein Start zählt nur bei einem beobachteten Wechsel von aus zu an.';
    protected const CARD = ['Verdichterlaufzeit', 'In Betrieb', 'h', 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18 M12 7v5l4 2'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Belegte Starts', $metrics['cycles'], '', 0);
        $this->metricRow('Laufzeitanteil', $metrics['duty'], '%');
        $this->metricRow('Status erfasst', $metrics['validCoverage'], '%');
    }
}
