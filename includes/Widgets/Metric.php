<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

use function Xwolf\Lambda\escapeAccount;

abstract class Metric extends Widget {
    protected const TEMPLATE = 'metric';

    abstract protected function details(array $metrics, string $key, string $unit): void;

    protected function metricRow(string $label, int|float|null $value, string $unit = '', int $digits = 2): void {
        echo '<div><dt>' . escapeAccount($label) . '</dt><dd>' . escapeAccount($this->metricText($value, $unit, $digits)) . '</dd></div>';
    }

    /** Decorative duplicate of the accessible interval table. Leave gaps between missing samples. */
    protected function metricTrend(array $intervals, string $key): void {
        $values = array_column($intervals, $key);
        $points = [];
        foreach ($values as $i => $value) {
            if ($value !== null && ($key === 'coverage' || $intervals[$i]['missing'] == 0)) {
                $points[$i] = $value;
            }
        }
        if (count($points) < 2) {
            return;
        }
        $low = min($points);
        $high = max($points);
        $path = '';
        $dots = '';
        $move = true;
        foreach ($values as $i => $value) {
            if (!isset($points[$i])) {
                $move = true;
                continue;
            }
            $x = round(4 + 232 * $i / (count($values) - 1), 2);
            $y = $low == $high ? 22 : round(40 - 36 * ($value - $low) / ($high - $low), 2);
            $path .= ($move ? 'M' : 'L') . "$x $y ";
            $dots .= '<circle cx="' . $x . '" cy="' . $y . '" r="2"/>';
            $move = false;
        }
        if ($path !== '') {
            echo '<svg class="trend" aria-hidden="true" viewBox="0 0 240 44" preserveAspectRatio="none" fill="currentColor">'
                . '<path d="' . $path . '" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>'
                . $dots . '</svg>';
        }
    }
}
