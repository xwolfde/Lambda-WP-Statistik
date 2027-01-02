<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Defrost extends Metric {
    protected const INFO = 'Die Abtauzeit umfasst alle Minuten mit WP-Status 10. Der Zeitanteil bezieht sich auf die Zeit mit gültigem WP-Status. Ein Start zählt nur bei einem beobachteten Übergang zum Abtauen. Ein bereits laufender Vorgang kann daher Minuten ohne neuen Start beitragen.';
    protected const CARD = ['Abtauvorgänge','Gesamte Abtauzeit','min','M12 2v20M3 7l18 10M3 17 21 7M8 4l4 4 4-4M8 20l4-4 4 4'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Belegte Starts', $metrics['defrostCount'], '', 0);
        $this->metricRow('Zeitanteil', $metrics['defrostShare'], '%');
        $this->metricRow('WP-Status erfasst', $metrics['stateTime'] / 3600, 'h');
    }
}
