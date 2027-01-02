<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\EnergySplit;

final class Operations extends Timeline {
    protected const INFO = 'Verdichter, Motor und Pumpen gelten bei positiver Modulation bzw. aktivem Ausgang als eingeschaltet. Abtauen entspricht WP-Status 10. Das Maximum je Abschnitt macht auch kurze Phasen sichtbar. Prozentwerte sind Ansteuerungen. Bei Schaltsignalen bedeutet 100 % ein aktives Signal. Lücken trennen Phasen. Ein Start zählt nur nach einer direkt vorhergehenden ausgeschalteten Minute.';
    protected const PEAK = true;
    protected const BODY = 'operations';
    protected const LIMIT = 50;

    public function collect(iterable $samples, int $start, int $end, int $step): array {
        $series = $previous = [];
        $last = null;
        $signals = ['defrost'=>['heatpump.21','Abtauen',null]] + EnergySplit::PARTS;
        $channels = array_column($signals, null, 0);
        foreach ($samples as [$stamp, $fields, $header]) {
            if ($header !== null) {
                $positions = [];
                foreach ($header as $i => $column) {
                    if (!isset($channels[$column['key']])) {
                        continue;
                    }
                    [$key,$label,$limit] = $channels[$column['key']];
                    $id = $key . ':' . $column['no'];
                    $positions[$id] = [$i + 1, $limit];
                    $series[$id] ??= ['label'=>$label . ' ' . $column['no'],'unit'=>'%',
                        'starts'=>0,'minutes'=>0,'phases'=>[],'bins'=>[]];
                }
            }
            $adjacent = $last === $stamp - 60;
            foreach ($series as $id => &$track) {
                [$index, $max] = $positions[$id] ?? [null,null];
                $value = $index !== null && is_numeric($fields[$index] ?? null) ? (float) $fields[$index] : null;
                if ($value !== null && $max === null) {
                    $value = in_array($value, [0.,1.,2.,3.,4.,5.,6.,7.,9.,10.,20.,30.,31.,40.], true)
                        ? ($value === 10.0 ? 100.0 : 0.0) : null;
                } elseif ($value !== null && $max === 1) {
                    $value = in_array($value, [0.0,1.0], true) ? $value * 100 : null;
                } elseif ($value < 0 || $value > 100) {
                    $value = null;
                }
                $prior = $adjacent ? ($previous[$id] ?? null) : null;
                $previous[$id] = $value;
                if ($prior > 0 && $value === 0.0 && $track['phases']) {
                    $track['phases'][array_key_last($track['phases'])]['closed'] = true;
                }
                if ($stamp < $start || $stamp >= $end || $value === null) {
                    continue;
                }
                $this->record($track, intdiv($stamp - $start, $step), $value);
                if ($value <= 0) {
                    continue;
                }
                $track['minutes']++;
                if (!$prior || $stamp === $start) {
                    $track['starts'] += (int) ($prior === 0.0);
                    $track['phases'][] = ['from'=>$stamp,'known'=>$prior === 0.0,'closed'=>false,'peak'=>0];
                    if (count($track['phases']) > self::LIMIT) {
                        array_shift($track['phases']);
                    }
                }
                $phase = &$track['phases'][array_key_last($track['phases'])];
                $phase['peak'] = max($phase['peak'], $value);
                $phase['until'] = $stamp + 60;
                unset($phase);
            }
            unset($track);
            $last = $stamp;
        }
        return $series;
    }
}
