<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Daily operating states from ordered, conflict-free UTC minutes. */
final class UptimeBar {
    public const LABELS = ['normal'=>'Normalbetrieb', 'heating'=>'Heizbetrieb', 'off'=>'Inaktiv',
        'missing'=>'Keine Daten', 'blocked'=>'Stör- oder Alarmsperre'];
    public const MONTHS = [1=>'Jan','Feb','Mär','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];

    public static function classify(?float $state, bool $waterOff, bool $heating): string {
        return match ($state) {
            30.0,31.0=>'blocked',
            5.0,6.0,7.0=>$waterOff && $heating ? 'heating' : 'normal',
            1.0,3.0,4.0,9.0,10.0=>'normal',
            0.0,2.0,20.0,40.0=>'off',
            default=>'missing',
        };
    }

    public static function year(iterable $minutes, int $year, DateTimeZone $zone): array {
        $first = new DateTimeImmutable("$year-01-01", $zone);
        $end = $first->modify('+1 year');
        $cursor = $first;
        $days = [];
        $counts = array_fill_keys(array_keys(self::LABELS), 0);
        while ($cursor < $end) {
            $next = $cursor->modify('+1 day');
            $days[] = ['date'=>$cursor->format('d.m.Y'), 'month'=>(int) $cursor->format('n'),
                'end'=>$next->getTimestamp(), 'minutes'=>['missing'=>intdiv($next->getTimestamp() - $cursor->getTimestamp(), 60)] + $counts];
            $cursor = $next;
        }
        $index = $events = 0;
        $previous = $last = null;
        $position = null;
        $water = $pumps = [];
        foreach ($minutes as [$stamp, $fields, $header]) {
            if ($header !== null) {
                $position = HourlyMetrics::positions($header)['state'];
                $water = $pumps = [];
                foreach ($header as $i => $column) {
                    if ($column['key'] === 'boiler.3') {
                        $water[] = $i + 1;
                    } elseif (in_array($column['key'], ['circuit.3','buffer.3'], true)) {
                        $pumps[] = $i + 1;
                    }
                }
            }
            while ($stamp >= $days[$index]['end']) {
                $index++;
            }
            $state = $position === null ? null : (float) $fields[$position];
            $waterOff = (bool) $water;
            foreach ($water as $i) {
                $waterOff = $waterOff && (float) $fields[$i] === 0.0;
            }
            $heating = false;
            foreach ($pumps as $i) {
                $heating = $heating || (float) $fields[$i] === 1.0;
            }
            $status = self::classify($state, $waterOff, $heating);
            if ($status === 'blocked' && ($previous !== 'blocked' || $last + 60 !== $stamp)) {
                $events++;
            }
            $last = $stamp;
            $previous = $status;
            $days[$index]['minutes']['missing']--;
            $days[$index]['minutes'][$status]++;
        }
        $months = [];
        foreach ($days as $day) {
            $values = $day['minutes'];
            $kind = 'missing';
            foreach (['blocked','heating','normal','off'] as $candidate) {
                if ($values[$candidate]) {
                    $kind = $candidate;
                    break;
                }
            }
            $parts = [];
            foreach (self::LABELS as $type => $label) {
                $counts[$type] += $values[$type];
                if ($values[$type]) {
                    $parts[] = $label . ' ' . intdiv($values[$type], 60) . ' h ' . ($values[$type] % 60) . ' min';
                }
            }
            $months[$day['month']][] = ['date'=>$day['date'], 'kind'=>$kind, 'description'=>implode(' · ', $parts)];
        }
        $known = array_sum($counts) - $counts['missing'];
        $availability = $known ? 100 * ($counts['normal'] + $counts['heating']) / $known : null;
        return compact('months','events','counts','availability','last','previous');
    }
}
