<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

/** Both bounding transitions must be observed. Only the neighbours may lie outside the window. */
abstract class PhaseLengths extends Diagnostics {
    private ?bool $previous = null;
    private int $minutes = 0;
    private ?float $ambient = null;

    abstract protected function signal(array $values): ?bool;
    abstract protected function complete(bool $active, int $minutes, ?float $ambient): void;

    protected function sample(array $values, bool $adjacent, bool $inside): void {
        $state = $this->signal($values);
        if (!$adjacent || $state === null || $this->previous === null) {
            $this->minutes = 0;
        } elseif ($state !== $this->previous) {
            if ($this->minutes) {
                $this->complete($this->previous, $this->minutes, $this->ambient);
            }
            $this->minutes = 0;
            $this->ambient = $values['ambient.0'];
            if ($inside) {
                $this->minutes = 1;
            }
        } elseif ($inside && $this->minutes) {
            $this->minutes++;
        }
        $this->previous = $state;
    }
}
