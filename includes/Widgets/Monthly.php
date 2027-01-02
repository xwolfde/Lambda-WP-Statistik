<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class Monthly extends Report {
    protected const INFO = 'Die Summenzeile berechnet die Arbeitszahl aus den Energiesummen aller gemeinsamen Minuten. Der CSV-Export enthält die Monatswerte für alle angezeigten Betriebsarten.';
    protected const BODY = 'monthly';

    protected function canExport(array $yearTotal): bool {
        return (bool) $this->visibleModes($yearTotal);
    }

    protected function periods(array $months, array $yearTotal): array {
        return array_combine(self::MONTHS, $months) + ['Jahr'=>$yearTotal];
    }
}
