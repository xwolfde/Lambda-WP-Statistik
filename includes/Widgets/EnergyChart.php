<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;
use DomainException;
use Xwolf\Lambda\{ElectricityTariff, TrendImports};

abstract class EnergyChart extends Widget {
    protected const TEMPLATE = 'energy-pie';

    public static function prepare(\Xwolf\Lambda\Accounts $a, int $actor, \Xwolf\Lambda\Config $config,
        \Xwolf\Lambda\ProfileTime $profileTime, array $overview, array $view, array $input, array &$widgetData): array {
        $splits = [];
        $powers = [];
        $diagramToken = null;
        $tariff = null;
        $device = $overview['device'];
        $showCosts = isset($view['layout']['totalCost']) || isset($view['layout']['costModes']) || isset($view['layout']['costParts']) || isset($view['layout']['annual']);
        if ($showCosts || isset($view['layout']['installation']) || isset($view['layout']['powerParts'])) {
            $snapshot = $a->query('SELECT r.snapshot, g.token FROM installation_revisions r
                LEFT JOIN installation_diagrams g ON g.tenant_id=r.tenant_id AND g.installation_id=r.installation_id
                JOIN tenant_memberships m ON m.tenant_id=r.tenant_id
                WHERE m.user_id=? AND m.active AND r.tenant_id=? AND r.device_id=?
                ORDER BY r.revision DESC LIMIT 1', $actor, $device['tenant_id'], $device['device_id'])->fetch();
            $diagramToken = $snapshot['token'] ?? null;
            $powers = json_decode($snapshot['snapshot'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
            if ($showCosts && isset($powers['day_price'])) {
                $tariff = new ElectricityTariff($powers, new \DateTimeZone($device['tz_name']));
            }
        }
        foreach (['powerModes','powerParts','costModes','costParts'] as $chart) {
            if (!isset($view['layout'][$chart])) {
                continue;
            }
            $window = $widgetData[$chart] ?? $overview;
            if (isset($window['problem'])) {
                continue;
            }
            if (!$tariff && str_starts_with($chart, 'cost')) {
                $widgetData[$chart] = ['problem'=>'Bitte unter Anlagen → Angaben bearbeiten → Stromkosten und Tarifzeiten den Strompreis hinterlegen.'];
                continue;
            }
            $slot = $window['start'] . ':' . $window['end'];
            try {
                $splits[$slot] ??= (new TrendImports($a, $actor, $config))
                    ->energySplit($device, $window['start'], $window['end'], $tariff);
                $splits[$chart] = $splits[$slot];
            } catch (DomainException $failure) {
                $widgetData[$chart] = ['problem'=>'Die Minutenwerte im Archiv sind nicht verfügbar.'];
            }
        }
        return compact('powers','splits','tariff','diagramToken');
    }
}
