<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use DomainException;
use Xwolf\Lambda\Widget;

/** Limit the plotted resolution independently of minute-level event detection. */
abstract class Timeline extends Widget {
    protected const TEMPLATE = 'timeline';

    protected function data(array $context, array $window): array {
        $start = $window['start'];
        $end = $window['end'];
        $step = max(60, (int) ceil(($end - $start) / 36000) * 60);
        try {
            $samples = $context['imports']->samples($window['device'], $start - 60, $end + 60);
            $series = $this->collect($samples, $start, $end, $step);
        } catch (DomainException $failure) {
            return ['timelineError'=>'Das Minutenarchiv ist nicht verfügbar.'];
        }
        $count = (int) ceil(($end - $start) / $step);
        return compact('series','step','count','start','end');
    }

    abstract public function collect(iterable $samples, int $start, int $end, int $step): array;

    protected function record(array &$track, int $bin, float $value): void {
        $track['bins'][$bin] ??= ['sum'=>0.0,'count'=>0,'peak'=>$value];
        $point = &$track['bins'][$bin];
        $point['sum'] += $value;
        $point['count']++;
        $point['peak'] = max($point['peak'], $value);
    }

    protected function points(array $bins): array {
        $points = [];
        foreach ($bins as $i => $bin) {
            $points[$i] = static::PEAK ? $bin['peak'] : $bin['sum'] / $bin['count'];
        }
        return $points;
    }
}
