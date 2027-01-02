<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;
use DomainException;
use Xwolf\Lambda\{PlantStatus, TrendImports};

abstract class Status extends Widget {
    protected const TEMPLATE = 'status';

    public static function prepare(\Xwolf\Lambda\Accounts $a, int $actor, \Xwolf\Lambda\Config $config,
        \Xwolf\Lambda\ProfileTime $profileTime, array $overview, array $view, array $input, array &$widgetData): array {
        $status = [];
        if (array_intersect_key($view['layout'], PlantStatus::TITLES)) {
            try {
                $status = (new TrendImports($a, $actor, $config))->latest($overview['device']);
            } catch (DomainException $failure) {
                $status = ['error'=>'Die letzte Messung konnte nicht aus dem Archiv gelesen werden.'];
            }
        }
        return compact('status');
    }
}
