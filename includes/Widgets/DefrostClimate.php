<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class DefrostClimate extends PhaseLengths {
    protected const GROUP = 'Außen beim Start';
    protected const INFO = 'Dauer zusammenhängender Minuten mit WP-Status 10. Die Außentemperatur zu Beginn bestimmt die 5-Grad-Klasse. Nur vollständig im Zeitraum liegende Vorgänge mit beobachtetem Start und Ende zählen. Ungültige Zustände und Lücken unterbrechen die Erfassung.';

    protected function signal(array $values): ?bool {
        $state = $values['heatpump.21'];
        return in_array($state, [0.,1.,2.,3.,4.,5.,6.,7.,9.,10.,20.,30.,31.,40.], true) ? $state === 10.0 : null;
    }

    protected function complete(bool $active, int $minutes, ?float $ambient): void {
        if ($active && $ambient !== null) {
            $lower = (int) floor($ambient / 5) * 5;
            $this->record($lower, $lower . ' bis unter ' . ($lower + 5) . ' °C', $minutes);
        }
    }
}
