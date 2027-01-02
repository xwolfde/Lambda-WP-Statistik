<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Lambda display slots. Never persist the binary trailer or use CSV identifiers as device IDs. */
final class OsziSettings {
    public const MAX_BYTES = 65536;
    private const GROUPS = ['ambient'=>'General', 'heatpump'=>'Wärmepumpe', 'circuit'=>'Heizkreis',
        'boiler'=>'Warmwasser', 'buffer'=>'Puffer'];

    public static function upload(array $file): array {
        Accounts::check(HttpGuard::upload($file, self::MAX_BYTES)
            && strtolower($file['name']) === 'oszisettings.csv', 'Bitte die Datei oszisettings.csv auswählen.');
        return self::parse((string) file_get_contents($file['tmp_name'], false, null, 0, self::MAX_BYTES + 1));
    }

    public static function parse(string $raw): array {
        Accounts::check(strlen($raw) <= self::MAX_BYTES, 'Die oszisettings.csv darf höchstens 64 KiB groß sein.');
        $text = explode("\0", $raw, 2)[0];
        Accounts::check($text === $raw || str_ends_with($text, "\n"), 'Unvollständige Zeile in oszisettings.csv.');
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $lines = explode("\n", rtrim(str_replace("\r\n", "\n", $text), "\n"));
        Accounts::check(array_shift($lines) === 'Color:;Name:;ID:' && count($lines) >= 1 && count($lines) <= 10,
            'Unbekannter Kopf oder ungültige Zeilenzahl in oszisettings.csv.');
        $slots = [];
        foreach ($lines as $index => $line) {
            $empty = $line === '-1;;0';
            Accounts::check($empty || (preg_match('~^(\d{1,5});([\p{L}\p{M}\p{N} .,_/+()%°²³µ#&=-]{1,480});(\d{1,20})$~uD', $line, $match)
                && (int) $match[1] <= 65535 && trim($match[2]) !== ''), 'Ungültiger Kurvenplatz ' . ($index + 1) . '.');
            [$color, $name, $id] = explode(';', $line);
            $slots[$index + 1] = ['name'=>$name, 'color'=>(int) $color, 'id'=>$id];
        }
        return $slots;
    }

    public function __construct(private Accounts $store, private int $actor) {
    }

    public function preview(array $target, array $slots): array {
        $device = $this->store->query("SELECT s.tenant_id,s.device_id,s.id FROM measurement_series s
            JOIN tenant_memberships m ON m.tenant_id=s.tenant_id
            WHERE m.active AND m.user_id=? AND s.tenant_id=? AND s.device_id=? AND s.boundary_key='trendlog_raw'",
            $this->actor, $target['tenant'], $target['device'])->fetch();
        $matches = $options = $previous = [];
        $series = '';
        $chartView = null;
        if ($device) {
            $series = implode(':', [$device['tenant_id'],$device['device_id'],$device['id']]);
            $options = TemperatureSeries::options($this->store, $this->actor, $device);
            $headers = $this->store->query("SELECT ANY_VALUE(i.header_json) FROM imports i
                JOIN source_ranges r ON r.tenant_id=i.tenant_id AND r.device_id=i.device_id AND r.import_id=i.id
                WHERE i.tenant_id=? AND i.device_id=? AND r.series_id=?
                GROUP BY SHA2(CAST(i.header_json AS BINARY),256)", $device['tenant_id'], $device['device_id'], $device['id']);
            while ($json = $headers->fetchColumn()) {
                foreach (json_decode($json, true) as $column) {
                    $group = self::GROUPS[$column['family']] ?? null;
                    if ($group !== null) {
                        $path = $group . '.' . trim($column['module']) . '.' . trim($column['label']);
                        $matches[$path][$column['key'] . ':' . $column['no']] = $column;
                    }
                }
            }
            foreach ((new DashboardViews($this->store, $this->actor))->read($device) as $key => $view) {
                if (isset($view['layout']['temperatures'])) {
                    $chartView ??= $key;
                }
                if (isset($view['oszi'])) {
                    $previous[$key] = $view;
                }
            }
        }
        $curves = [];
        foreach ($slots as $number => $slot) {
            $hits = $matches[$slot['name']] ?? [];
            $message = match (true) {
                $slot['name'] === ''=>'Leerplatz',
                !$matches=>'Noch keine passenden Trendlogs',
                !$hits=>'Kein Treffer im Logkopf',
                count($hits) > 1=>'Mehrdeutige Zuordnung',
                default=>'',
            };
            if ($message === '') {
                $column = reset($hits);
                $key = TemperatureSeries::key($column['key'], (int) $column['no']);
                $message = $options[$key] ?? 'Erkannt, keine unterstützte Temperaturkurve';
                if (isset($options[$key])) {
                    $curves[$number] = ['key'=>$key] + $slot;
                }
            }
            $slots[$number]['message'] = $message;
        }
        return compact('slots','series','curves','previous','device','chartView');
    }

    /** Check the same seven-day interval that opens from the preview. */
    public function coverage(array $preview, TrendImports $service): array {
        if (!$preview['curves']) {
            return [];
        }
        try {
            $window = (new Dashboard($this->store, $this->actor))->read(['series'=>$preview['series'],'period'=>'week']);
        } catch (\DomainException $error) {
            return [];
        }
        if (empty($window['temperatures']['points'])) {
            return [];
        }
        $extra = array_diff_key(array_column($preview['curves'], 'name', 'key'), TemperatureMap::SENSORS);
        $additional = [];
        if ($extra) {
            try {
                $additional = $service->extraTemperatures($window, $extra);
            } catch (\DomainException $error) {
                $additional = null;
            }
        }
        $coverage = [];
        foreach ($preview['curves'] as $number => $curve) {
            $key = $curve['key'];
            $points = isset($extra[$key]) ? $additional : $window['temperatures']['points'];
            if ($points !== null) {
                $coverage[$number] = (int) (array_sum(array_column($points, $key . '_s')) / 60);
            }
        }
        return $coverage;
    }

    /** Create a new view only. Existing views and installation revisions stay untouched. */
    public function save(array $preview, array $input): string {
        $selection = [];
        foreach ($preview['curves'] as $number => $curve) {
            if (($input['slot_' . $number] ?? '') === 'yes') {
                $selection[$number] = $curve;
            }
        }
        Accounts::check($selection, 'Bitte mindestens eine zugeordnete Temperatur auswählen.');
        $views = new DashboardViews($this->store, $this->actor);
        $standard = $views->read($preview['device'])['standard'];
        return $views->save(['view_series'=>$preview['series'], 'view'=>'standard', 'mode'=>'copy',
            'revision'=>(string) $standard['revision'], 'view_id'=>(string) $standard['id'],
            'new_title'=>$input['new_title'] ?? '', 'width_temperatures'=>'12','visible_temperatures'=>'yes'], $selection);
    }
}
