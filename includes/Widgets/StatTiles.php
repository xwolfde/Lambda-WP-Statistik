<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class StatTiles extends Report {
    protected const TEMPLATE = 'stat-tiles';
    protected const INFO = [
        'totalPower'=>'Für den Stromverbrauch wird die gemessene elektrische Leistung der Wärmepumpe in kW mit der jeweiligen Messdauer in Stunden multipliziert und aufsummiert. Der Tagesdurchschnitt rechnet den Verbrauch auf 24 Stunden mit gültigen Strommesswerten um.',
        'totalHeat'=>'Die Nettowärme ist die Summe der gemessenen Wärmeleistung in kW multipliziert mit der jeweiligen Messdauer in Stunden. Negative Beiträge, etwa beim Abtauen, verringern die Summe. Der Tagesdurchschnitt bezieht sich auf 24 Stunden mit gültigen Wärmemesswerten.',
        'totalCost'=>'Für jede Messminute wird der Stromverbrauch mit dem dann gültigen Preis je kWh multipliziert. Die Summe berücksichtigt Tarifwechsel und Nachtpreise, aber keinen Grundpreis. Der mittlere Preis ist die Summe der Kosten geteilt durch den Verbrauch. Die Tageskosten beziehen sich auf 24 Stunden mit gültigen Strommesswerten.',
        'meanOutdoor'=>'Für den Mittelwert wird jede gemessene Außentemperatur nach ihrer Messdauer gewichtet. Zeiten ohne Messwert bleiben unberücksichtigt. Die beiden Grenzwerte zeigen die niedrigste und die höchste gemessene Außentemperatur.',
        'runPerStart'=>'Die mittlere Laufzeit ergibt sich aus den Verdichterstunden geteilt durch die Zahl der Verdichterstarts. Laufzeit und Starts beim Abtauen bleiben unberücksichtigt. Ein Start zählt, wenn der Verdichter in zwei aufeinanderfolgenden Messminuten von Stillstand zu Betrieb wechselt. Ohne Start gibt es keinen Mittelwert.',
        'heatingDaily'=>'Die Heizlaufzeit pro Tag ergibt sich aus den Verdichterstunden im Heizbetrieb geteilt durch die erfassten Stunden und multipliziert mit 24. Die Pufferladung zählt zum Heizen. Die separat ausgewiesenen Warmwasserstunden sind darin nicht enthalten.',
        'startsDaily'=>'Die Zahl der Verdichterstarts ohne Abtauung wird durch die erfassten Minuten geteilt und mit 1.440 multipliziert. Das ergibt die Starts je 24 Stunden. Ein Start zählt beim Wechsel von Stillstand zu Betrieb in zwei aufeinanderfolgenden Messminuten.',
        'defrostCycles'=>'Ein Abtauzyklus zählt, wenn die Wärmepumpe von einer Messminute zur nächsten in den Zustand Abtauen wechselt. Der Stromverbrauch während der Abtauminuten wird in kWh angegeben. Sein Anteil ergibt sich aus diesem Verbrauch geteilt durch den gesamten gemessenen Stromverbrauch der Wärmepumpe, multipliziert mit 100.',
    ];

    protected function data(array $context, array $window): array {
        $s = $window['summary'];
        $rows = $context['cardTotals'] ?? [];
        $all = ($rows['total'] ?? []) + self::EMPTY;
        $heat = ($rows['heating'] ?? []) + self::EMPTY;
        $water = ($rows['water'] ?? []) + self::EMPTY;
        $ice = ($rows['defrost'] ?? []) + self::EMPTY;
        $cost = $context['tariff'] && $all['powerTime'] && !$all['unpriced'] ? $all['cost'] : null;
        $days = $all['minutes'] / 1440;
        $starts = $all['transitions'] ? $all['starts'] - $ice['starts'] : null;
        $run = ($all['run'] - $ice['run']) / 60;
        $duration = $starts ? $run / $starts : null;
        $ambient = $s['outdoor'] === null ? '' : $this->metricText($s['outdoorMin'] / 100, '°C', 1)
            . ' bis ' . $this->metricText($s['outdoorMax'] / 100, '°C', 1);
        $price = $cost !== null && $all['electric'] > 0 ? 'Ø ' . $this->metricText($cost * 3600000 / $all['electric'], '€/kWh', 3)
            . ' · ' . $this->metricText($cost * 1440 / $all['powerTime'], '€/Tag') : '';
        $defrost = $s['defrostCount'] === 0 && !$s['defrost'] && $all['powerTime'] ? 0 : null;
        if ($ice['powerTime']) {
            $defrost = $ice['electric'] / 3600000;
        }
        $share = $defrost !== null && $all['electric'] > 0
            ? $this->metricText(100 * $defrost * 3600000 / $all['electric'], '%') . ' · ' . $this->metricText($defrost, 'kWh') : '';
        $tile = match ($context['widgetKey']) {
            'totalPower'=>[$s['power'],'kWh',1,$this->daily($s['power'], $s['electric'] ?? 0)],
            'totalHeat'=>[$s['net'],'kWh',1,$this->daily($s['net'], $s['heat'] ?? 0)],
            'totalCost'=>[$cost,'€',2,$price ?: ($cost === null ? 'Tarif oder Messwerte fehlen' : '')],
            'meanOutdoor'=>[$s['outdoor'],'°C',1,$ambient],
            'runPerStart'=>[$duration,'h',1,$starts !== null ? $this->metricText($run, 'h', 1) . ' / ' . $starts . ' Starts'
                . ($heat['valid'] ? ' · davon ' . $this->metricText($heat['run'] / 60, 'h Heizen', 1) : '') : ''],
            'heatingDaily'=>[$heat['valid'] ? $heat['run'] / 60 / $days : null,'h/Tag',1,
                $heat['valid'] ? $this->metricText($heat['run'] / 60, 'h Heizen', 1)
                    . ($water['valid'] ? ' · ' . $this->metricText($water['run'] / 60, 'h Warmwasser', 1) : '') : ''],
            'startsDaily'=>[$starts !== null ? $starts / $days : null,'',1,
                $starts !== null ? $starts . ' Starts ohne Abtauung' . ($duration ? ' · Ø ' . $this->metricText($duration, 'h', 1) : '') : ''],
            'defrostCycles'=>[$s['defrostCount'],'Zyklen',0,$share],
        };
        return compact('tile');
    }

    private function daily(?float $energy, int $seconds): string {
        return $seconds && $energy !== null ? 'Ø ' . $this->metricText($energy * 86400 / $seconds, 'kWh pro Tag', 1) : '';
    }
}
