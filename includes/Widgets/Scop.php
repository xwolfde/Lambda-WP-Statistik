<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DateTimeZone;
use DomainException;
use Xwolf\Lambda\{DashboardViews, ElectricityTariff, TrendImports};

final class Scop extends Report {
    protected const TEMPLATE = 'scop';
    protected const INFO = [
        'ratioFrost'=>'Für Heizminuten unter 0 °C Außentemperatur wird die Summe der Nettowärme durch den Stromverbrauch derselben Minuten geteilt. Pufferladung zählt zum Heizen, Abtauung und Warmwasser sind ausgeschlossen.',
        'ratioMild'=>'Für Heizminuten ab 0 °C und unter 10 °C Außentemperatur wird die Summe der Nettowärme durch den Stromverbrauch derselben Minuten geteilt. Pufferladung zählt zum Heizen, Abtauung und Warmwasser sind ausgeschlossen.',
        'ratioWarm'=>'Für Heizminuten ab 10 °C Außentemperatur wird die Summe der Nettowärme durch den Stromverbrauch derselben Minuten geteilt. Pufferladung zählt zum Heizen, Abtauung und Warmwasser sind ausgeschlossen.',
        'ratioHeating'=>'Die Arbeitszahl für das Heizen ergibt sich aus der Nettowärme für Heizkreise und Pufferladung geteilt durch den Stromverbrauch derselben Minuten. Die Zuordnung wird anhand von Betriebszustand und Pumpensignalen geschätzt. Es zählen nur Minuten mit beiden Messwerten.',
        'ratioWater'=>'Die Arbeitszahl für Warmwasser ergibt sich aus der Nettowärme der Warmwasserladung geteilt durch den Stromverbrauch derselben Minuten. Die Zuordnung wird anhand von Betriebszustand und Ladesignalen geschätzt. Es zählen nur Minuten mit beiden Messwerten.',
        'ratioTotal'=>'Die gesamte Arbeitszahl ergibt sich aus der Summe der Nettowärme geteilt durch die Summe des Stromverbrauchs. Es zählen alle Minuten mit beiden Messwerten, auch bei Abtauung und Bereitschaft. Ohne positiven Stromverbrauch lässt sich die Arbeitszahl nicht berechnen.',
    ];

    /** Read the archive only once for all cards that require minute data. */
    public static function totals(TrendImports $imports, array $overview, array $layout,
        DateTimeZone $zone, ?ElectricityTariff $tariff): array {
        if (!isset($overview['start'], $overview['end']) || !array_intersect(array_keys($layout),
            [...DashboardViews::HEATING_BANDS,'dailyHeating','ratioHeating','ratioWater','totalCost','runPerStart','heatingDaily','startsDaily','defrostCycles'])) {
            return [];
        }
        $sum = [];
        try {
            $start = $overview['start'];
            $bands = (bool) array_intersect(array_keys($layout), DashboardViews::HEATING_BANDS);
            $samples = $imports->samples($overview['device'], $start - 60, $overview['end']);
            $daily = isset($layout['dailyHeating']);
            foreach (self::aggregate($samples, $zone, $tariff, $start, $bands, $daily) as $date => $day) {
                if ($daily) {
                    $sum['daily'][$date] = $day;
                }
                self::merge($sum, $day);
            }
        } catch (DomainException $error) {
            return [];
        }
        return $sum;
    }

    protected function data(array $context, array $window): array {
        $mode = match ($context['widgetKey']) {
            'ratioHeating'=>'heating', 'ratioWater'=>'water', 'ratioTotal'=>'total',
            default=>$context['widgetKey'],
        };
        $row = ($context['cardTotals'][$mode] ?? []) + self::EMPTY;
        $heat = $row['pairTime'] ? $row['paired'] / 3600000 : null;
        $power = $row['pairTime'] ? $row['input'] / 3600000 : null;
        if ($mode === 'total') {
            $heat = $window['summary']['pairedHeat'];
            $power = $window['summary']['pairedPower'];
        }
        $ratio = $power > 0 ? $heat / $power : null;
        $angle = $ratio === null ? null : round(180 * max(0, min(1, $ratio / $context['scopMax'])) - 90, 2);
        return ['gauge'=>compact('heat','power','ratio','angle')];
    }
}
