<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class CycleLengths extends PhaseLengths {
    protected const GROUP = 'Phase · Dauer';
    protected const INFO = 'Positive Verdichtermodulation bedeutet Lauf, null bedeutet Stillstand. Nur vollständige Phasen mit beiden beobachteten Übergängen zählen. Datenlücken und angeschnittene Phasen bleiben außen vor. Die Balken zeigen die Häufigkeit je Dauerklasse.';

    protected function signal(array $values): ?bool {
        return $values['heatpump.11'] === null ? null : $values['heatpump.11'] > 0;
    }

    protected function complete(bool $active, int $minutes, ?float $ambient): void {
        [$index,$label] = match (true) {
            $minutes < 5=>[0,'1–4 min'],
            $minutes < 15=>[1,'5–14 min'],
            $minutes < 30=>[2,'15–29 min'],
            $minutes < 60=>[3,'30–59 min'],
            $minutes < 120=>[4,'60–119 min'],
            default=>[5,'ab 120 min'],
        };
        $this->record(($active ? 0 : 6) + $index, ($active ? 'Lauf' : 'Stillstand') . ' · ' . $label, $minutes);
    }
}
