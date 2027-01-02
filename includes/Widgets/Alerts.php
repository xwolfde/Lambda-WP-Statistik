<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DateTimeImmutable;
use DomainException;
use Xwolf\Lambda\{MeasurementAlerts, Widget};

final class Alerts extends Widget {
    protected const TEMPLATE = 'alerts';
    protected const INFO = 'Die Liste prüft die importierten Messminuten im Dashboard-Zeitraum. Kritisch bedeutet, dass der Regler eine Störung meldet. Warnungen und Hinweise sind Beobachtungen anhand vorläufiger Vergleichsgrenzen. Der Heizbetrieb wird aus Betriebszustand und Pumpensignalen geschätzt. Ab 5 K unter Soll über 60 Heizminuten erscheint ein Hinweis. Ab insgesamt 120 bestätigten Minuten oder 60 Minuten am Stück mit mindestens 7 K wird daraus eine Warnung. Kurze Abtau- und Anlaufpausen bis 30 Minuten zählen nicht zur Dauer. Messlücken trennen die Vorgänge. Die Angaben sind keine technische Diagnose.';

    protected function data(array $context, array $window): array {
        $zone = $context['profileTime']->zone;
        $first = (new DateTimeImmutable('@' . $window['start']))->setTimezone($zone)->setTime(0, 0)->modify('-30 days');
        try {
            $samples = $context['imports']->samples($window['device'], $first->getTimestamp(), $window['end']);
            $scan = new MeasurementAlerts($window['start'], $zone);
            return ['alerts'=>$scan->scan($samples)];
        } catch (DomainException $error) {
            return ['alerts'=>null];
        }
    }

    /** Keep the original episodes for details, but show adjacent matches together. */
    public static function groups(array $events): array {
        $groups = [];
        foreach ($events as $event) {
            $i = array_key_last($groups);
            $severity = $event['severity'];
            if ($i === null || ($severity !== 1 && !isset($event['items']))
                || $groups[$i]['severity'] !== $severity || $groups[$i]['title'] !== $event['title']) {
                $groups[] = ['severity'=>$severity, 'title'=>$event['title'], 'from'=>$event['from'],
                    'until'=>$event['from'], 'seconds'=>0, 'items'=>[], 'episodes'=>0];
                $i = array_key_last($groups);
            }
            $groups[$i]['episodes']++;
            if (isset($event['long'], $event['strong'])) {
                $groups[$i]['long'] = ($groups[$i]['long'] ?? 0) + (int) $event['long'];
                $groups[$i]['strong'] = ($groups[$i]['strong'] ?? 0) + (int) $event['strong'];
            }
            foreach ($event['items'] ?? [$event] as $part) {
                $groups[$i]['items'][] = $part + ['episode'=>$groups[$i]['episodes']];
                $groups[$i]['seconds'] += max(0, $part['until'] - max($part['from'], $groups[$i]['until']));
                $groups[$i]['until'] = max($groups[$i]['until'], $part['until']);
            }
        }
        foreach ($groups as $i => $group) {
            if (!isset($group['long'])) {
                continue;
            }
            $duration = 'mindestens 5 K für insgesamt ≥ 120 min';
            $magnitude = 'mindestens 7 K für 60 min am Stück';
            $reason = match (true) {
                $group['severity'] === 2 => 'mindestens 5 K für 60–119 min',
                !$group['strong'] => $duration,
                !$group['long'] => $magnitude,
                $group['long'] === $group['episodes'] && $group['strong'] === $group['episodes'] => $duration . ' und ' . $magnitude,
                default => $duration . ' oder ' . $magnitude,
            };
            $groups[$i]['title'] .= ' · ' . $reason . ($group['episodes'] > 1 ? ' je Vorgang' : '');
        }
        return $groups;
    }

    protected function icon(int $level): void {
        ?>
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <?php if (!$level) { ?>
                <path d="M12 2 23 21H1Z M12 9v5 M12 17v.2"/>
            <?php } else { ?>
                <circle cx="12" cy="12" r="10"/>
                <path d="<?= $level === 1 ? 'M12 7v6 M12 17v.2' : 'M12 7v.2 M12 11v6' ?>"/>
            <?php } ?>
        </svg>
        <?php
    }
}
