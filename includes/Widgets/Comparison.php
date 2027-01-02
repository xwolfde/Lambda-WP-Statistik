<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class Comparison extends Report {
    protected const INFO = 'Der letzte verfügbare Messtag in Profilzeit ist der Bezugspunkt. Monat und Jahr beginnen am jeweiligen Kalenderanfang. Gesamt umfasst alle verfügbaren Messzeiten.';
    protected const BODY = 'comparison';

    protected function periods(array $days): array {
        $last = array_key_last($days);
        $lastDay = new \DateTimeImmutable($last, new \DateTimeZone('UTC'));
        $previous = $lastDay->modify('-1 day');
        $month = $year = $total = [];
        foreach ($days as $date => $values) {
            self::merge($total, $values);
            if (substr($date, 0, 4) === substr($last, 0, 4)) {
                self::merge($year, $values);
                if (substr($date, 0, 7) === substr($last, 0, 7)) {
                    self::merge($month, $values);
                }
            }
        }
        return [
            'Letzter Messtag'=>[$lastDay->format('d.m.Y'), $days[$last]],
            'Vortag'=>[$previous->format('d.m.Y'), $days[$previous->format('Y-m-d')] ?? []],
            'Monat'=>[self::MONTHS[(int) $lastDay->format('n') - 1] . ' ' . $lastDay->format('Y'), $month],
            'Jahr'=>[$lastDay->format('Y'), $year],
            'Gesamt'=>[null, $total],
        ];
    }
}
