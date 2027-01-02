<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\{Installations, Widget};

final class Installation extends Widget {
    protected const TEMPLATE = 'installation';
    protected const INFO = 'Die Angaben stammen aus der Anlagenverwaltung und zeigen immer den aktuellen Stand, auch bei historischen Messzeiträumen. Ein Strich steht für eine fehlende Angabe.';

    protected function data(array $context, array $window): array {
        $device = $context['overview']['device'];
        $values = $context['powers'];
        $descriptions = [];
        if (!$context['guestMode']) {
            $descriptions['Anlagenname'] = $device['plant'];
            $descriptions['Wärmepumpe'] = $device['label'];
        }
        foreach (['model','firmware','hydraulics','circuit_count'] as $field) {
            $descriptions[Installations::FIELDS[$field]] = $values[$field] ?? '';
        }
        foreach (['dhw'=>'Warmwasserspeicher', 'buffer'=>'Pufferspeicher'] as $field => $label) {
            $presence = $values[$field . '_present'] ?? '';
            $litres = $values[$field . '_litres'] ?? '';
            $descriptions[$label] = Installations::PRESENCE[$presence] ?? '–';
            if ($presence === 'yes' && $litres !== '') {
                $descriptions[$label] .= ' · ' . $litres . ' l';
            }
        }
        $descriptions['Strommessung'] = $values['boundary'] ?? '';
        $diagramDevice = array_intersect_key($values, array_flip([
            'model','hydraulics','circuit_count','dhw_present','dhw_litres','buffer_present','buffer_litres',
        ]));
        $diagramName = '';
        $imageToken = null;
        if (!$context['guestMode']) {
            $diagramDevice['label'] = $device['label'];
            $diagramDevice += array_intersect_key($values, array_flip(['circuits','buffers','hot_water']));
            $diagramName = $device['plant'];
            $imageToken = $context['diagramToken'] ?? null;
        }
        return compact('descriptions','diagramDevice','diagramName','imageToken');
    }
}
