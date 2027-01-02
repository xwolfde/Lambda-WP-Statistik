<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DateTimeImmutable;
use DateTimeZone;

/** Daily price window in installation time. Prices are in euro cents per kWh. */
final class ElectricityTariff {
    private array $history = [];

    public function __construct(array $values, private DateTimeZone $zone) {
        foreach (self::rows($values) as $row) {
            if (isset($row['day_price'])) {
                $this->history[$row['valid_from'] ?? ''] = $row;
            }
        }
        krsort($this->history);
    }

    /** Keep form fields flat for the installation snapshots and trendlog updates. */
    public static function rows(array $input): array {
        $rows = [];
        foreach ($input as $key => $value) {
            if (preg_match('/^(valid_from|day_price|dual_rate|night_price|night_from|night_until|remove_rate)(?:_(\d+))?$/D', $key, $matches)) {
                $rows[$matches[2] ?? 0][$matches[1]] = $value;
            }
        }
        return array_values($rows);
    }

    public static function settings(array $input): array {
        $history = [];
        foreach (self::rows($input) as $row) {
            if (($row['remove_rate'] ?? '') === 'yes') {
                continue;
            }
            $date = $row['valid_from'] ?? '';
            $prices = self::prices($row);
            if (!$prices && $date === '') {
                continue;
            }
            Accounts::check($prices, 'Bitte für den Tarifwechsel einen Normalpreis angeben.');
            Accounts::check($date === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])), 'Bitte ein gültiges Tarifdatum angeben.');
            Accounts::check(!isset($history[$date]), 'Pro Startdatum und ohne Datum ist jeweils nur ein Tarif möglich.');
            $history[$date] = ['valid_from'=>$date] + $prices;
        }
        ksort($history);
        $values = [];
        foreach (array_values($history) as $i => $row) {
            foreach ($row as $field => $value) {
                $values[$field . ($i ? '_' . $i : '')] = $value;
            }
        }
        return $values;
    }

    private static function prices(array $input): array {
        $dual = ($input['dual_rate'] ?? '') === 'yes';
        if (!$dual && trim($input['day_price'] ?? '') === '') {
            return [];
        }
        $values = [];
        foreach ($dual ? ['day_price','night_price'] : ['day_price'] as $field) {
            $price = str_replace(',', '.', trim($input[$field] ?? ''));
            Accounts::check(preg_match('/^\d{1,4}(?:\.\d{1,4})?$/D', $price),
                'Bitte für jeden aktiven Tarif einen Strompreis in ct/kWh mit bis zu vier Nachkommastellen angeben.');
            $values[$field] = $price;
        }
        if ($dual) {
            $values['dual_rate'] = 'yes';
            foreach (['night_from','night_until'] as $field) {
                $time = $input[$field] ?? '';
                Accounts::check(preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time),
                    'Bitte Beginn und Ende des Nacht- oder WP-Tarifs in Stunden und Minuten angeben.');
                $values[$field] = $time;
            }
            Accounts::check($values['night_from'] !== $values['night_until'], 'Beginn und Ende müssen verschieden sein.');
        }
        return $values;
    }

    public function at(int $stamp): array {
        $local = (new DateTimeImmutable('@' . $stamp))->setTimezone($this->zone);
        $day = $local->format('Y-m-d');
        foreach ($this->history as $date => $values) {
            if ($date > $day) {
                continue;
            }
            if (!isset($values['night_price'])) {
                return [$date, false];
            }
            $time = $local->format('H:i');
            $from = $values['night_from'];
            $until = $values['night_until'];
            return [$date, $from < $until ? $time >= $from && $time < $until : $time >= $from || $time < $until];
        }
        return ['missing', false];
    }

    public static function label(string $date): string {
        return $date === '' ? 'Ohne Startdatum' : 'Ab ' . implode('.', array_reverse(explode('-', $date)));
    }

    /** Price only covered energy, grouped both by rate and by consumer. */
    public function costs(EnergySplit $split, bool $estimate, array $powers): array {
        $items = $rates = [];
        $missing = $priced = $euros = 0.0;
        $covered = false;
        foreach ($split->byRate as $date => $bands) {
            foreach ($bands as $band => $data) {
                $energy = [];
                if ($estimate) {
                    foreach ($data['minutes'] ?? [] as $field => $minutes) {
                        if (isset($powers[$field])) {
                            $energy[$field] = $minutes * (float) $powers[$field] / 60000;
                        }
                    }
                } else {
                    foreach ($data['modes'] ?? [] as $mode => $ws) {
                        $energy[$mode] = $ws / 3600000;
                    }
                }
                if (!$energy) {
                    continue;
                }
                $kwh = array_sum($energy);
                if ($date === 'missing') {
                    $missing += $kwh;
                    continue;
                }
                $covered = true;
                $rate = $this->history[$date];
                $price = $rate[$band . '_price'];
                $cost = $kwh * (float) $price / 100;
                $rates[] = compact('date','band','rate','price','kwh','cost');
                $priced += $kwh;
                $euros += $cost;
                foreach ($energy as $id => $amount) {
                    $items[$id] = ($items[$id] ?? 0) + $amount * (float) $price / 100;
                }
            }
        }
        return compact('items','rates','missing','priced','euros','covered');
    }
}
