<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Display UTC instants in the signed-in user's local time. */
final class ProfileTime {
    public readonly DateTimeZone $zone;

    public function __construct(Accounts $store, int $actor) {
        $name = $store->query('SELECT timezone FROM user_preferences WHERE user_id=?', $actor)->fetchColumn();
        $this->zone = new DateTimeZone($name ?: 'Europe/Berlin');
    }

    public function database(?string $utc): string {
        if ($utc === null) {
            return '–';
        }
        return $this->format((new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp(), true);
    }

    public function format(int $timestamp, bool $seconds = false): string {
        $local = (new DateTimeImmutable('@' . $timestamp))->setTimezone($this->zone);
        $label = $local->format($seconds ? 'd.m.Y H:i:s' : 'd.m.Y H:i');
        // Distinguish repeated local times, including non-hour daylight saving changes.
        foreach ([-86400, 86400] as $delta) {
            $other = (new DateTimeImmutable('@' . ($timestamp + $delta)))->setTimezone($this->zone);
            $shift = $local->getOffset() - $other->getOffset();
            if ($shift && $local->setTimestamp($timestamp + $shift)->getOffset() === $other->getOffset()) {
                return $label . ($shift > 0 ? ' (1)' : ' (2)');
            }
        }
        return $label;
    }
}
