<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;
use DomainException;
use Xwolf\Lambda\TrendImports;

final class Uptime extends Widget {
    protected const INFO = 'Ein Block steht für einen Kalendertag in deiner Profilzeitzone. Eine protokollierte Stör- oder Alarmsperre (Status 30 oder 31) hat Vorrang, danach folgen Heizbetrieb und Normalbetrieb einschließlich Bereitschaft. Heizbetrieb wird aus Verdichterstart oder Regelung mit aktiver Heizkreis- oder Pufferpumpe und ausgeschalteter Warmwasserladung abgeleitet. Warnungen allein belegen keinen Ausfall. Grau steht für inaktive Zustände oder fehlende Daten. Die Verfügbarkeit ist der Anteil von Normal- und Heizbetrieb an den Minuten mit bekanntem Zustand. Lücken zählen nicht mit und trennen Sperrphasen. Die Tagesdetails zeigen auch kurze Zustände.';
    protected const TEMPLATE = 'uptime';

    public static function prepare(\Xwolf\Lambda\Accounts $a, int $actor, \Xwolf\Lambda\Config $config,
        \Xwolf\Lambda\ProfileTime $profileTime, array $overview, array $view, array $input, array &$widgetData): array {
        $requestedYear = $input['uptime_year'] ?? null;
        $uptimeYear = in_array($requestedYear, array_map('strval', $overview['years']), true)
            ? (int) $requestedYear : $overview['years'][0];
        $uptime = null;
        if (isset($view['layout']['uptime'])) {
            try {
                $uptime = (new TrendImports($a, $actor, $config))
                    ->uptime($overview['device'], $uptimeYear, $profileTime->zone);
            } catch (DomainException $failure) {
                $uptime = null;
            }
        }
        return compact('uptimeYear','uptime');
    }
}
