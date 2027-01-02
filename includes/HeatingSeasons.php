<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Infer seasons from the first heating circuit in chronological UTC hours. */
final class HeatingSeasons {
    public const DEFAULT_DAYS = 5;
    public const MAX_DAYS = 365;

    public static function detect(iterable $hours, DateTimeZone $zone, int $threshold = self::DEFAULT_DAYS): array {
        $days = [];
        foreach ($hours as $hour) {
            $local = (new DateTimeImmutable($hour['hour_utc'], new DateTimeZone('UTC')))->setTimezone($zone);
            $date = $local->format('Y-m-d');
            $days[$date] ??= ['on'=>false, 'seconds'=>0];
            if ($hour['circuit_target_max_x100'] > 0) {
                $days[$date]['on'] = true;
            } elseif ($hour['circuit_target_min_x100'] !== null && (int) $hour['circuit_target_min_x100'] === 0) {
                $days[$date]['seconds'] += (int) $hour['circuit_target_s'];
            }
        }

        $seasons = [];
        $start = $next = $lastOn = null;
        $on = $off = 0;
        foreach ($days as $date => $day) {
            $midnight = new DateTimeImmutable($date, $zone);
            if ($next !== $date) {
                $on = $off = 0;
            }
            $tomorrow = $midnight->modify('+1 day');
            $next = $tomorrow->format('Y-m-d');
            $complete = $day['seconds'] === $tomorrow->getTimestamp() - $midnight->getTimestamp();
            $on = $day['on'] ? $on + 1 : 0;
            $off = !$day['on'] && $complete ? $off + 1 : 0;
            if ($day['on']) {
                $lastOn = $date;
            }
            if ($start === null && $on === $threshold) {
                $start = $midnight->modify('-' . ($threshold - 1) . ' days')->format('Y-m-d');
            }
            if ($start !== null && $off === $threshold) {
                $seasons[$start] = ['end'=>$lastOn, 'open'=>false];
                $start = null;
            }
        }
        if ($start !== null) {
            $seasons[$start] = ['end'=>array_key_last($days), 'open'=>true];
        }
        return array_reverse($seasons, true);
    }
}
