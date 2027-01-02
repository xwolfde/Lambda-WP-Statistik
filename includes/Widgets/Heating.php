<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Heating extends Metric {
    protected const INFO = 'Der Vorlauf ist die gemessene Temperatur des Wassers, das in Heizkreis 1 fließt. Der Sollvorlauf ist die von der Regelung angestrebte Temperatur. Beide Mittelwerte beziehen sich jeweils auf die gültigen Messzeiten.';
    protected const CARD = ['Heizkreis 1','Mittlerer Vorlauf','°C','M2 12h20M6 4v16M12 4v16M18 4v16'];

    protected function details(array $metrics, string $key, string $unit): void {
        $this->metricRow('Mittlerer Sollvorlauf', $metrics['target'], '°C');
        $this->metricRow('Vorlauf erfasst', $metrics['flowTime'] / 3600, 'h');
    }
}
