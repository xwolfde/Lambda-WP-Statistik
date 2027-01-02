<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Stable hourly channels and additional temperature signals found in this series. */
final class TemperatureSeries {
    public const DEFAULTS = ['ambient'=>'Außentemperatur','flow'=>'WP-Vorlauf','return'=>'WP-Rücklauf'];
    private const GROUPS = ['circuit'=>'Heizkreis','buffer'=>'Puffer','boiler'=>'Brauchwasser'];
    private const CHANNELS = [
        'circuit'=>[0=>'Vorlauf',1=>'Rücklauf',2=>'Sollvorlauf',5=>'Raum 5 min',6=>'Raum 60 min'],
        'buffer'=>[0=>'oben',1=>'unten',2=>'Sollvorlauf'],
        'boiler'=>[0=>'oben',1=>'unten',2=>'Sollvorlauf',4=>'Zirkulation',6=>'Frischwasser'],
    ];
    private const HOURLY = [
        'ambient_0_1'=>'ambient','heatpump_0_1'=>'flow','heatpump_1_1'=>'return',
        'circuit_0_1'=>'circuit_flow','circuit_2_1'=>'circuit_target',
        'buffer_0_1'=>'buffer_top','buffer_1_1'=>'buffer_bottom',
        'boiler_0_1'=>'dhw_top','boiler_1_1'=>'dhw_bottom',
    ];

    public static function key(string $signal, int $number): string {
        $id = str_replace('.', '_', $signal) . '_' . $number;
        return self::HOURLY[$id] ?? $id;
    }

    public static function options(Accounts $store, int $actor, array $device): array {
        $headers = $store->query("SELECT DISTINCT c.channel,c.module_no FROM imports i
            JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
            JOIN JSON_TABLE(i.header_json, '$[*]' COLUMNS(channel VARCHAR(64) PATH '$.key',
                module_no INT PATH '$.no')) AS c
            WHERE m.user_id=? AND m.active AND i.tenant_id=? AND i.device_id=? AND i.accepted_rows>0
            AND (SUBSTRING_INDEX(c.channel,'.',1) IN ('circuit','buffer','boiler')
                OR (c.channel IN ('ambient.1','heatpump.2') AND c.module_no=1)) AND c.module_no>0
            AND EXISTS (SELECT 1 FROM source_ranges r WHERE r.tenant_id=i.tenant_id AND r.import_id=i.id
                AND r.device_id=i.device_id AND r.series_id=?) ORDER BY c.module_no",
            $actor, $device['tenant_id'], $device['device_id'], $device['id']);
        $modules = array_fill_keys(array_keys(self::GROUPS), []);
        $options = self::DEFAULTS;
        foreach ($headers as $row) {
            if ($row['channel'] === 'ambient.1' || $row['channel'] === 'heatpump.2') {
                $options[self::key($row['channel'], 1)] = $row['channel'] === 'ambient.1'
                    ? 'Außentemperatur · Mittel 1 h' : 'Energiequelle · Eintritt';
                continue;
            }
            [$family, $channel] = explode('.', $row['channel'], 2);
            $modules[$family][(int) $row['module_no']][$channel] = true;
        }
        foreach ($modules as $family => $numbers) {
            foreach ($numbers as $number => $channels) {
                $name = self::GROUPS[$family] . ($family === 'circuit' || count($numbers) > 1 || $number !== 1 ? ' ' . $number : '');
                foreach (array_intersect_key(self::CHANNELS[$family], $channels) as $channel => $label) {
                    $options[self::key($family . '.' . $channel, $number)] = $name . ' · ' . $label;
                }
            }
        }
        return $options;
    }

    public static function selected(array $options, mixed $input): array {
        $keys = is_array($input) ? array_filter($input, 'is_string') : [];
        $selection = [];
        foreach ($keys as $key) {
            if (isset($options[$key])) {
                $selection[$key] = $options[$key];
            }
        }
        return $selection ?: self::DEFAULTS;
    }
}
