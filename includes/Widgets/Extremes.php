<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

abstract class Extremes extends Metric {
    protected function details(array $metrics, string $key, string $unit): void {
        foreach (['Min'=>'Minimum','Max'=>'Maximum'] as $suffix => $label) {
            $extreme = $metrics[$key . $suffix] ?? null;
            $this->metricRow($label, $extreme === null ? null : $extreme / 100, $unit);
        }
        $this->metricRow('Erfasst', $metrics[$key . 'Time'] / 3600, 'h');
    }
}
