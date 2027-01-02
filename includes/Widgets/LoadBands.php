<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

abstract class LoadBands extends Diagnostics {
    protected const UNIT = 'K';
    protected const GROUP = 'Verdichterlast';
    protected const COUNT = 'Minuten';

    abstract protected function measure(array $values): ?float;

    protected function sample(array $values, bool $adjacent, bool $inside): void {
        $load = $values['heatpump.11'];
        if (!$inside || !$load) {
            return;
        }
        $value = $this->measure($values);
        if ($value !== null) {
            $upper = (int) ceil($load / 20) * 20;
            $this->record($upper, '> ' . ($upper - 20) . ' bis ' . $upper . ' %', $value);
        }
    }
}
