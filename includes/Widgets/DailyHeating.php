<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DateTimeImmutable;
use DateTimeZone;
use Xwolf\Lambda\Widget;

final class DailyHeating extends Widget {
    protected const TEMPLATE = 'daily-heating';
    protected const INFO = 'Die Linie zeigt je Tag die Nettowärme im Heizbetrieb geteilt durch den Stromverbrauch derselben Minuten. Die Zuordnung einschließlich Pufferladung wird aus Betriebszustand und Pumpensignalen geschätzt. Die Balken zeigen das Mittel aller gültigen Außentemperaturen des Tages. Helle Balken und offene Punkte markieren unvollständige Tage. Die Extremwerte berücksichtigen nur vollständige Tage.';

    public static function points(array $days, DateTimeZone $zone, int $start, int $end): array {
        $date = (new DateTimeImmutable('@' . $start))->setTimezone($zone)->setTime(0, 0);
        $points = $complete = [];
        while ($date->getTimestamp() < $end) {
            $next = $date->modify('+1 day');
            $expected = ($next->getTimestamp() - $date->getTimestamp()) / 60;
            $day = $days[$date->format('Y-m-d')] ?? [];
            $heat = $day['heating'] ?? [];
            $minutes = $day['total']['ambientCount'] ?? 0;
            $temp = $minutes ? $day['total']['ambientSum'] / $minutes : null;
            $az = ($heat['input'] ?? 0) > 0 ? $heat['paired'] / $heat['input'] : null;
            $full = $minutes == $expected && ($heat['minutes'] ?? 0) === ($heat['pairTime'] ?? 0);
            if ($full && $az !== null) {
                $complete[count($points)] = $az;
            }
            $points[] = compact('az','temp','full') + ['date'=>$date->format('d.m.Y')];
            $date = $next;
        }
        foreach ($complete ? [min($complete),max($complete)] : [] as $value) {
            $points[array_search($value, $complete, true)]['extreme'] = true;
        }
        return $points;
    }

    protected function data(array $context, array $window): array {
        $points = self::points($context['cardTotals']['daily'] ?? [], $context['profileTime']->zone, $window['start'], $window['end']);
        $temps = array_filter(array_column($points, 'temp'), 'is_numeric');
        $ratios = array_filter(array_column($points, 'az'), 'is_numeric');
        $low = floor(min([0, ...$temps]) / 5) * 5;
        $step = max(1, ceil((max([0, ...$temps]) - $low) / 5));
        $base = $ratios ? floor(min($ratios)) : 0;
        $unit = max(1, ceil((max([0, ...$ratios]) - $base) / 5));
        return compact('points','low','step','base','unit','temps','ratios');
    }
}
