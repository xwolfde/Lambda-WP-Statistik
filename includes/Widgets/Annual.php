<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class Annual extends Report {
    protected const INFO = 'Monatlicher WP-Strom und Arbeitspreis nach Tarifhistorie in Anlagenzeit. Ohne Grundpreis, Hochrechnung oder Ersatzwerte. Bei fehlendem Tarif bleibt der Kostenwert offen.';
    protected const BODY = 'annual';

    protected function figures(array $values, bool $priced): array {
        $row = ($values['total'] ?? []) + self::EMPTY;
        $energy = $row['powerTime'] ? $row['electric'] / 3600000 : null;
        $cost = $priced && !$row['unpriced'] && $energy !== null ? $row['cost'] : null;
        return [$energy, $cost, $row['powerTime'] / 60];
    }
}
