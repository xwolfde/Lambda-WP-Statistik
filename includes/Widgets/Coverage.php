<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Coverage extends Metric {
    protected const INFO = 'Die Abdeckung vergleicht die erfassten Minuten mit der gesamten ausgewählten Zeit. Auch in einer erfassten Minute können einzelne Messwerte fehlen. Auffällige Werte betreffen einzelne Messkanäle. Abgeleitete Zeit bezeichnet die zugeordnete zweite Stunde bei der Umstellung auf Winterzeit.';
    protected const CARD = ['Datenqualität', 'Zeitliche Abdeckung', '%', 'M12 2 4 5v6q0 7 8 11 8-4 8-11V5z M8 12l3 3 5-6'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Fehlende Zeit', $metrics['missing'], 'min', 0);
        $this->metricRow('Auffällige Werte', $metrics['invalid'], 'h', 0);
        $this->metricRow('Zeit abgeleitet', $metrics['uncertain'], 'h', 0);
    }
}
