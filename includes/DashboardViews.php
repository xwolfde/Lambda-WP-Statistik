<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Personal views for one authorized trendlog series. */
final class DashboardViews {
    public const WIDGETS = [
        'net'=>'Energie', 'ratio'=>'Arbeitszahl', 'runtime'=>'Verdichterlaufzeit', 'coverage'=>'Datenqualität',
        'temperatures'=>'Temperaturverlauf', 'intervals'=>'Messwerte und Datenqualität im Detail',
        'heating'=>'Heizkreis 1', 'water'=>'Warmwasserspeicher', 'charge'=>'Warmwasserladung',
    ] + PlantStatus::TITLES + [
        'outdoor'=>'Außentemperatur', 'spread'=>'Temperaturspreizung', 'load'=>'Verdichterlast',
        'defrost'=>'Abtauvorgänge', 'buffer'=>'Puffertemperaturen',
        'powerModes'=>'WP-Strom nach Betriebszustand', 'powerParts'=>'Strom je Anlagenteil · Schätzung',
        'heatmap'=>'Temperatur-Heatmap',
        'costModes'=>'Stromkosten der Wärmepumpe', 'costParts'=>'Stromkosten je Anlagenteil · Schätzung',
        'uptime'=>'Anlagenbetrieb im Jahresverlauf',
        'comparison'=>'Betrieb im Zeitvergleich', 'monthly'=>'Monatsbilanz', 'annual'=>'Jahresverbrauch und Stromkosten',
        'operations'=>'Betriebszeiten und Verdichterlast', 'bufferPower'=>'Pufferladung und Energiemanagement',
        'sourceDelta'=>'Quellenspreizung', 'lift'=>'Temperaturhub im Kältekreis',
        'hotGas'=>'Heißgastemperatur nach Last', 'defrostClimate'=>'Abtaudauer nach Außentemperatur',
        'cycleLengths'=>'Lauf- und Stillstandszeiten',
        'ratioHeating'=>'Arbeitszahl Heizen',
        'totalPower'=>'Strom gesamt',
        'installation'=>'Anlage',
        'ratioWater'=>'Arbeitszahl Warmwasser',
        'ratioTotal'=>'Arbeitszahl Gesamt',
        'totalHeat'=>'Wärme gesamt',
        'totalCost'=>'Stromkosten',
        'meanOutdoor'=>'Ø Außentemperatur',
        'runPerStart'=>'Ø Laufzeit pro Start',
        'heatingDaily'=>'Laufzeit Heizen',
        'startsDaily'=>'Ø Starts pro Tag',
        'defrostCycles'=>'Abtauung',
        'ratioFrost'=>'Arbeitszahl Heizen · unter 0 °C außen',
        'ratioMild'=>'Arbeitszahl Heizen · 0 bis unter 10 °C außen',
        'ratioWarm'=>'Arbeitszahl Heizen · ab 10 °C außen',
        'dailyHeating'=>'Arbeitszahl Heizen und Außentemperatur pro Tag',
        'alerts'=>'Auffälligkeiten im Messverlauf',
    ];
    public const HEATING_BANDS = ['ratioFrost','ratioMild','ratioWarm'];
    public const GAUGES = ['ratioHeating','ratioWater','ratioTotal'];
    public const RATIOS = ['ratio', ...self::GAUGES, ...self::HEATING_BANDS];
    public const TILES = ['totalPower','totalHeat','totalCost','meanOutdoor','runPerStart','heatingDaily','startsDaily','defrostCycles'];
    private const DEFAULTS = [
        'standard'=>['Standard', ['net','ratio','runtime','coverage','temperatures','intervals']],
        'cards'=>['Kennkarten', [...self::GAUGES, ...self::HEATING_BANDS, ...self::TILES, 'installation']],
        'status'=>['Anlagenstatus', ['status_heatpump','status_ambient','status_emanager','status_circuit','status_boiler','status_buffer','uptime']],
        'pump'=>['Wärmepumpe', ['status_heatpump','status_emanager','runtime','load','defrost','spread','operations','cycleLengths','sourceDelta','lift','hotGas','defrostClimate','temperatures','powerModes','costModes','powerParts','costParts']],
        'heating'=>['Heizbetrieb', ['status_circuit','heating','outdoor', ...self::HEATING_BANDS,'dailyHeating','temperatures','heatmap','defrostClimate']],
        'water'=>['Warmwasser', ['status_boiler','water','charge','temperatures']],
        'storage'=>['Puffer', ['status_buffer','buffer','bufferPower','temperatures','heatmap']],
        'reports'=>['Auswertung', ['annual','comparison','monthly','cycleLengths','alerts']],
        'all'=>['Alle Widgets', []],
    ];

    public function __construct(private Accounts $store, private int $actor) {
    }

    public static function hasRange(string $key): bool {
        return isset(Widgets\Diagnostics::TYPES[$key])
            || in_array($key, ['temperatures','intervals','heatmap','operations','bufferPower'], true);
    }

    public static function widths(string $key): array {
        if (in_array($key, [...self::TILES, ...self::RATIOS], true)) {
            return [3,4,6];
        }
        if (isset(PlantStatus::TITLES[$key])) {
            return [3,4,6,12];
        }
        return isset(Widgets\Diagnostics::TYPES[$key]) || in_array($key, ['alerts','dailyHeating','installation','temperatures','intervals','powerModes','powerParts','heatmap','costModes','costParts','uptime','comparison','monthly','annual','operations','bufferPower'], true) ? [6,12] : [3,4];
    }

    public static function initial(string $key): int {
        if (isset(PlantStatus::TITLES[$key])) {
            return 4;
        }
        if ($key !== 'ratio' && in_array($key, self::RATIOS, true)) {
            return 4;
        }
        return match ($key) {
            'alerts','dailyHeating','installation','temperatures','intervals','heatmap','uptime','comparison','monthly','annual','operations','bufferPower','cycleLengths'=>12, 'heating','water','charge'=>4,
            'sourceDelta','lift','hotGas','defrostClimate','powerModes','powerParts','costModes','costParts'=>6, default=>3,
        };
    }

    /** Display each card once in the order of its first appearance in a preset. */
    private static function allTypes(): array {
        $types = [];
        foreach (self::DEFAULTS as [$name, $widgets]) {
            $types += array_flip($widgets);
        }
        return array_keys($types + self::WIDGETS);
    }

    private function hasBuffer(array $device): bool {
        return $this->store->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(r.snapshot,'$.buffer_present'))
            FROM installation_revisions r JOIN tenant_memberships m ON m.tenant_id=r.tenant_id
            WHERE m.user_id=? AND m.active AND r.tenant_id=? AND r.device_id=? ORDER BY r.revision DESC LIMIT 1",
            $this->actor, $device['tenant_id'], $device['device_id'])->fetchColumn() === 'yes';
    }

    public function read(array $device, bool $includeHidden = false): array {
        $views = [];
        foreach (self::DEFAULTS as $key => [$title, $types]) {
            $layout = [];
            foreach ($types ?: self::allTypes() as $type) {
                $layout[$type] = self::initial($type);
            }
            $views[$key] = compact('title','layout') + ['id'=>0,'revision'=>0,'system'=>true];
        }
        $showBuffer = $includeHidden || $this->hasBuffer($device);
        $rows = $this->store->query('SELECT d.id,d.title,d.revision,w.widget_type,w.grid_span,w.settings
            FROM dashboards d JOIN dashboard_widgets w ON w.tenant_id=d.tenant_id AND w.dashboard_id=d.id
            JOIN tenant_memberships m ON m.tenant_id=d.tenant_id AND m.user_id=d.owner_id
            WHERE m.active AND d.owner_id=? AND d.tenant_id=? AND w.device_id=? AND w.series_id=?
            ORDER BY d.id,w.sort_order', $this->actor, $device['tenant_id'], $device['device_id'], $device['id']);
        $names = array_column(self::DEFAULTS, 0);
        $system = array_combine($names, array_keys(self::DEFAULTS));
        foreach ($rows as $row) {
            $key = $system[$row['title']] ?? 'v' . $row['id'];
            // A personal view may already have used the new preset's name.
            $settings = json_decode($row['settings'], true);
            if ($key === 'status' && empty($settings['statusPreset'])) {
                $key = 'v' . $row['id'];
            }
            if (in_array($key, ['storage','reports','cards'], true) && ($settings['preset'] ?? '') !== $key) {
                $key = 'v' . $row['id'];
            }
            $type = $row['widget_type'];
            $legacy = match ($type) {
                'scop'=>self::GAUGES, 'statTiles'=>self::TILES, default=>[],
            };
            if (!$legacy && !isset(self::WIDGETS[$type])) {
                continue;
            }
            if (empty($views[$key]['id'])) {
                $views[$key] = ['id'=>$row['id'],'revision'=>$row['revision'],'title'=>$row['title'],
                    'system'=>isset(self::DEFAULTS[$key]),'layout'=>[]];
            }
            // Expand old groups in place, keeping their visibility until the next save.
            if ($legacy) {
                foreach ($legacy as $card) {
                    $views[$key]['options'][$card] = self::initial($card);
                    if (empty($settings['hidden'])) {
                        $views[$key]['layout'][$card] = self::initial($card);
                    }
                }
                continue;
            }
            $allowed = self::widths($type);
            $span = (int) $row['grid_span'];
            $width = in_array($span, $allowed, true) ? $span : max($allowed);
            $views[$key]['options'][$type] = $width;
            if ($type === 'temperatures' && isset($settings['oszi'])) {
                $views[$key]['oszi'] = $settings['oszi'];
            }
            if (empty($settings['hidden'])) {
                $views[$key]['layout'][$type] = $width;
            }
        }
        foreach ($views as $key => $view) {
            $views[$key]['options'] ??= $view['layout'];
            foreach (array_diff_key(self::WIDGETS, $views[$key]['options']) as $type => $label) {
                $views[$key]['options'][$type] = self::initial($type);
                if ($key === 'all') {
                    $views[$key]['layout'][$type] = self::initial($type);
                }
            }
        }
        if (!$showBuffer) {
            unset($views['storage']);
        }
        foreach ($views as $slug => &$preset) {
            $preset['slug'] = $slug;
        }
        return $views;
    }

    private function remove(int $tenant, int $id): void {
        $this->store->query('DELETE FROM dashboard_widgets WHERE tenant_id=? AND dashboard_id=?', $tenant, $id);
        $this->store->query('DELETE FROM dashboards WHERE tenant_id=? AND id=? AND owner_id=?', $tenant, $id, $this->actor);
    }

    /** Authentication holds the write lock and wraps this operation in a transaction. */
    public function save(array $input, ?array $oszi = null): string {
        $series = $input['view_series'] ?? '';
        $device = $this->store->query("SELECT s.tenant_id,s.device_id,s.id FROM measurement_series s
            JOIN tenant_memberships m ON m.tenant_id=s.tenant_id WHERE m.user_id=? AND m.active AND m.role_key='admin'
            AND s.boundary_key='trendlog_raw' AND CONCAT_WS(':',s.tenant_id,s.device_id,s.id)=?",
            $this->actor, $series)->fetch();
        Accounts::check($device, 'Diese Messreihe ist nicht verfügbar.');
        $tenant = $device['tenant_id'];
        if (($input['mode'] ?? '') === 'reset_defaults') {
            Accounts::check(($input['confirm'] ?? '') === 'yes', 'Bitte das Zurücksetzen bestätigen.');
            foreach ($this->read($device, true) as $preset) {
                if ($preset['system'] && $preset['id']) {
                    $this->remove($tenant, $preset['id']);
                }
            }
            return 'standard';
        }
        $views = $this->read($device);
        $key = $input['view'] ?? '';
        $view = $views[$key] ?? null;
        $mode = $input['mode'] ?? '';
        Accounts::check($view && in_array($mode, ['save','copy','remove'], true)
            && (string) $view['revision'] === ($input['revision'] ?? '')
            && (string) $view['id'] === ($input['view_id'] ?? ''), 'Ansicht wurde geändert. Bitte neu laden.');
        $id = $mode === 'copy' ? 0 : $view['id'];
        if ($mode === 'remove') {
            Accounts::check($id && ($input['confirm'] ?? '') === 'yes', 'Bitte die Änderung bestätigen.');
            $this->remove($tenant, $id);
            return $view['system'] ? $key : 'standard';
        }
        $title = $mode === 'copy' ? trim($input['new_title'] ?? '') :
            ($view['system'] ? $view['title'] : trim($input['title'] ?? ''));
        Accounts::check(preg_match('/^.{1,120}$/uD', $title), 'Bitte einen Namen mit bis zu 120 Zeichen eingeben.');
        foreach ($views as $other => $item) {
            Accounts::check(($mode === 'save' && $other === $key) || strcasecmp($item['title'], $title) !== 0,
                'Dieser Ansichtsname ist bereits vergeben.');
        }
        Accounts::check($title !== 'Puffer' || $key === 'storage' && $mode === 'save' || ($view['title'] === $title && $mode === 'save'), 'Dieser Ansichtsname ist reserviert.');
        $layout = [];
        foreach ($input as $field => $value) {
            if (!str_starts_with((string) $field, 'width_')) {
                continue;
            }
            $type = substr($field, 6);
            if ($value === '') {
                continue;
            }
            Accounts::check(isset(self::WIDGETS[$type]) && ctype_digit($value)
                && in_array((int) $value, self::widths($type), true), 'Ungültige Widgetbreite.');
            $layout[$type] = (int) $value;
        }
        $visible = [];
        foreach ($layout as $type => $span) {
            if (($input['visible_' . $type] ?? '') === 'yes') {
                $visible[$type] = true;
            }
        }
        Accounts::check($visible, 'Bitte mindestens ein Widget auswählen.');
        if (!$id) {
            $id = 1 + (int) $this->store->query('SELECT MAX(id) FROM dashboards WHERE tenant_id=?', $tenant)->fetchColumn();
            $this->store->query('INSERT INTO dashboards (tenant_id,id,owner_id,title,time_filter) VALUES(?,?,?,?,JSON_OBJECT())',
                $tenant, $id, $this->actor, $title);
        } else {
            $this->store->query('UPDATE dashboards SET title=?,revision=revision+1 WHERE tenant_id=? AND id=? AND owner_id=?',
                $title, $tenant, $id, $this->actor);
            $this->store->query('DELETE FROM dashboard_widgets WHERE tenant_id=? AND dashboard_id=?', $tenant, $id);
        }
        $position = 0;
        foreach ($layout as $type => $span) {
            $position++;
            $settings = [];
            if ($type === 'temperatures' && ($oszi ?? $view['oszi'] ?? null)) {
                $settings['oszi'] = $oszi ?? $view['oszi'];
            }
            if ($view['system'] && $mode === 'save') {
                $settings['preset'] = $key;
            }
            if ($key === 'status' && $mode === 'save') {
                $settings['statusPreset'] = true;
            }
            if (!isset($visible[$type])) {
                $settings['hidden'] = true;
            }
            $this->store->query('INSERT INTO dashboard_widgets VALUES(?,?,?,?,?,?,?,?,?)',
                $tenant, $id, array_search($type, array_keys(self::WIDGETS), true) + 1,
                $device['device_id'], $device['id'], $type, $position, $span,
                json_encode((object) $settings, JSON_THROW_ON_ERROR));
        }
        return $mode === 'copy' ? 'v' . $id : $key;
    }
}
