<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class CostModes extends EnergyChart {
    protected const INFO = 'Die Kosten ergeben sich aus der gemeldeten WP-Stromaufnahme je Minute und dem dann geltenden Arbeitspreis in der Anlagenzeit. Heizen und Warmwasser werden anhand der Betriebszustände und Ladeausgänge zugeordnet. Uneindeutige Minuten bleiben separat. Der Tarif wechselt am jeweiligen Startdatum um Mitternacht in der Zeitzone der Anlage. Grundpreis und fehlende Messzeiten sind nicht enthalten. Die Summe wird vor dem Runden gebildet.';
}
