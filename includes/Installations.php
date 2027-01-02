<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Read and write technical metadata only within active tenant memberships. */
final class Installations {
    public const FIELDS = [
        'name' => 'Anlagenname',
        'timezone' => 'Zeitzone der Anlage',
        'label' => 'Bezeichnung der Wärmepumpe',
        'model' => 'Lambda-Modell',
        'firmware' => 'Firmware',
        'hydraulics' => 'Hydraulikschema',
        'circuit_count' => 'Anzahl der Heizkreise',
        'dhw_present' => 'Warmwasserspeicher vorhanden?',
        'dhw_litres' => 'Warmwasserspeicher (Liter)',
        'buffer_present' => 'Pufferspeicher vorhanden?',
        'buffer_litres' => 'Pufferspeicher (Liter)',
        'boundary' => 'Was erfasst die Strommessung?',
        'circuits' => 'Heizkreise · Bezeichnungen',
        'hot_water' => 'Warmwasser · Bezeichnungen',
        'buffers' => 'Puffer · Bezeichnungen',
    ];

    public const PRESENCE = [''=>'Unbekannt', 'yes'=>'Ja', 'no'=>'Nein'];
    public const HELP = [
        'timezone'=>'Wähle die Zeitzone am Standort der Anlage. Für Deutschland gilt Europe/Berlin. Die Zeitzone bestimmt die Zuordnung der lokalen Logzeiten.',
        'label'=>'Frei wählbarer Name für die Geräteauswahl, zum Beispiel „Wärmepumpe im Garten“. Die Modellnummer gehört ins nächste Feld.',
        'model'=>'Startseite → Wärmepumpe → i → λ → Seite 2 „Wärmepumpe Versionsinfo“ → Wärmepumpentyp. Alternativ findest du das Modell auf dem Typenschild. Die Seriennummer wird nicht benötigt.',
        'firmware'=>'Startseite → Zahnräder → Systemeinstellungen → SW-Version. Übernimm den Softwarestand der Regelung. Konfig-Version und Parameter-Version sind eigene Angaben.',
        'hydraulics'=>'Die Modulkacheln der Startseite geben einen Überblick. Das Hydraulikschema beschreibt, wie Wärmepumpe, Speicher und Heizkreise verbunden sind. Trage die Schemanummer oder eine kurze Beschreibung aus dem Anlagenplan des Fachbetriebs ein.',
        'circuit_count'=>'Startseite → Zahnräder → Systemeinstellungen → Puzzle mit Zahnrad → Konfiguration Module. Zähle auf allen Seiten die getrennt geregelten Heizkreise in der Spalte Modultyp. Mehrere Rohrschleifen desselben Kreises zählen einmal. Prüfe im Zweifel den Hydraulikplan oder lasse das Feld leer.',
        'dhw_present'=>'Startseite → Brauchwasser zeigt die Warmwasserbereitung. Wird warmes Trinkwasser in einem Speicher bereitgehalten? Prüfe den Hydraulikplan oder die Beschreibung des Speichers. Ein Warmwassermodul im Log allein belegt keinen Trinkwasserspeicher.',
        'buffer_present'=>'Startseite → Puffer zeigt die Regelung des Puffers. Ein Pufferspeicher bevorratet Heizungswasser. Prüfe den Hydraulikplan oder das Inbetriebnahmeprotokoll. Bei einem Kombispeicher die ausgewiesenen Bereiche getrennt betrachten.',
        'dhw_litres'=>'Optional bei Ja. Trage das Nennvolumen für Trinkwarmwasser in Litern laut Typenschild oder Datenblatt ein. Bei mehreren Speichern die Volumina dieser Art addieren.',
        'buffer_litres'=>'Optional bei Ja. Trage das Nennvolumen des Heizwasserpuffers in Litern laut Typenschild oder Datenblatt ein. Bei mehreren Puffern die Volumina addieren.',
        'boundary'=>'Startseite → Blitz in der Hand → Blitz mit Zahnrad → Konfiguration E-Manager → E-Meter Messpunkt. Dieser Eintrag allein zeigt nicht, welche Verbraucher die WP-Stromaufnahme umfasst. Prüfe das Messkonzept oder den Stromlaufplan. Trage beispielsweise „Verdichter und Ventilator, ohne Heizstab“ ein. Bei Unsicherheit leer lassen. Die Angabe ändert die Berechnung nicht.',
    ];

    public function __construct(private Accounts $store, private int $actor) {
    }

    public function memberships(): array {
        return $this->store->query('SELECT t.id,t.name,m.role_key FROM tenants t
            JOIN tenant_memberships m ON m.tenant_id=t.id WHERE m.user_id=? AND m.active
            ORDER BY t.name,t.id', $this->actor)->fetchAll();
    }

    /** Rows include the current manual attributes for each device. */
    public function overview(): array {
        $rows = $this->store->query('SELECT i.tenant_id,i.id,i.name,i.tz_name,g.token AS diagram_token,d.id AS device_id,d.label,
            (SELECT MAX(revision) FROM installation_revisions WHERE tenant_id=i.tenant_id AND installation_id=i.id) AS revision,
            (SELECT snapshot FROM installation_revisions WHERE tenant_id=i.tenant_id AND device_id=d.id
                ORDER BY revision DESC LIMIT 1) AS snapshot
            FROM installations i JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
            LEFT JOIN installation_diagrams g ON g.tenant_id=i.tenant_id AND g.installation_id=i.id
            LEFT JOIN devices d ON d.tenant_id=i.tenant_id AND d.installation_id=i.id
            WHERE m.user_id=? AND m.active ORDER BY i.name,i.id,d.label,d.id', $this->actor);
        $result = [];
        foreach ($rows as $row) {
            $tenant = $row['tenant_id'];
            $id = $row['id'];
            $result[$tenant][$id] ??= [
                'name' => $row['name'], 'timezone' => $row['tz_name'],
                'revision' => $row['revision'] ?? 0, 'devices' => [], 'diagram_token' => $row['diagram_token'],
            ];
            if ($row['device_id'] !== null) {
                $result[$tenant][$id]['devices'][$row['device_id']] =
                    ['name' => $row['name'], 'timezone' => $row['tz_name'], 'label' => $row['label']]
                    + json_decode($row['snapshot'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
            }
        }
        return $result;
    }

    public function history(int $tenant, int $installation): array {
        return $this->store->query('SELECT r.revision,r.changed_utc,r.origin,r.snapshot FROM installation_revisions r
            JOIN tenant_memberships m ON m.tenant_id=r.tenant_id
            WHERE m.user_id=? AND m.active AND r.tenant_id=? AND r.installation_id=?
            ORDER BY r.revision DESC', $this->actor, $tenant, $installation)->fetchAll();
    }

    public function powerLabels(int $tenant, int $device): array {
        $columns = [];
        if ($device) {
            $rows = $this->store->query("SELECT DISTINCT c.channel,c.module_no FROM imports i
                JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
                JOIN JSON_TABLE(i.header_json, '$[*]' COLUMNS(channel VARCHAR(64) PATH '$.key',
                    module_no INT PATH '$.no')) AS c
                WHERE m.user_id=? AND m.active AND i.tenant_id=? AND i.device_id=? AND c.module_no<>1",
                $this->actor, $tenant, $device);
            foreach ($rows as $row) {
                $columns[] = ['key'=>$row['channel'],'no'=>$row['module_no']];
            }
        }
        return EnergySplit::labels($columns);
    }

    /** Preserve additional module ratings even before the first local trendlog import. */
    public static function savedPowerLabels(array $values): array {
        $labels = [];
        foreach ($values as $field => $value) {
            if (preg_match('/^watts_([a-z]+)_(0|[1-9][0-9]{0,4})$/D', $field, $parts) && isset(EnergySplit::PARTS[$parts[1]])) {
                $labels[$field] = EnergySplit::PARTS[$parts[1]][1] . ' ' . $parts[2];
            }
        }
        return $labels;
    }

    private function values(array $input): array {
        $values = [];
        foreach (self::FIELDS as $key => $label) {
            $value = trim($input[$key] ?? '');
            Accounts::check(mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= 120
                && !preg_match('/[[:cntrl:]]/', $value), $label . ' darf höchstens 120 Zeichen ohne Steuerzeichen enthalten.');
            $values[$key] = $value;
        }
        Accounts::check($values['name'] !== '' && $values['label'] !== '', 'Bitte Anlage und Wärmepumpe benennen.');
        foreach ($this->powerLabels((int) $input['tenant'], (int) $input['device']) + self::savedPowerLabels($input) as $field => $label) {
            $watts = str_replace(',', '.', trim($input[$field] ?? ''));
            if ($watts !== '') {
                Accounts::check(preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $watts) && (float) $watts > 0
                    && (float) $watts <= 1000000, 'Bitte für ' . $label . ' eine positive Leistung bis 1.000.000 W angeben oder das Feld leer lassen.');
                $values[$field] = $watts;
            }
        }
        foreach (['circuit_count','dhw_litres','buffer_litres'] as $key) {
            $number = $values[$key];
            Accounts::check($number === '' || (ctype_digit($number) && ($key === 'circuit_count' || (int) $number > 0)),
                self::FIELDS[$key] . ' muss eine ganze Zahl ab ' . ($key === 'circuit_count' ? '0' : '1') . ' sein.');
        }
        foreach (['dhw','buffer'] as $type) {
            $present = $values[$type . '_present'];
            Accounts::check(isset(self::PRESENCE[$present]), 'Bitte Ja, Nein oder Unbekannt wählen.');
            Accounts::check($present === 'yes' || $values[$type . '_litres'] === '',
                self::FIELDS[$type . '_litres'] . ' kann nur bei einem vorhandenen Speicher angegeben werden.');
        }
        Accounts::check(in_array($values['timezone'], timezone_identifiers_list(), true), 'Bitte eine gültige IANA-Zeitzone wählen.');
        return $values + ElectricityTariff::settings($input);
    }

    /** Caller holds a transaction. Lock the tenant before allocating IDs and checking revisions. */
    public function save(array $input, string $origin = 'manual'): int {
        foreach (['tenant','installation','device','revision'] as $key) {
            Accounts::check(isset($input[$key]) && ctype_digit($input[$key]) && strlen($input[$key]) <= 10);
        }
        $tenant = (int) $input['tenant'];
        $id = (int) $input['installation'];
        $device = (int) $input['device'];
        $a = $this->store;
        Accounts::check($a->db->inTransaction());
        Accounts::check($a->query("SELECT t.id FROM tenants t JOIN tenant_memberships m ON m.tenant_id=t.id
            WHERE t.id=? AND m.user_id=? AND m.active AND m.role_key='admin' FOR UPDATE",
            $tenant, $this->actor)->fetchColumn(), 'Keine Berechtigung für diese Anlage.');
        $values = $this->values($input);
        $revision = 0;
        if ($id === 0) {
            Accounts::check(!$device && (int) $input['revision'] === 0);
            $id = $this->nextId('installations', $tenant);
            $a->query('INSERT INTO installations(tenant_id,id,name,tz_name) VALUES(?,?,?,?)',
                $tenant, $id, $values['name'], $values['timezone']);
            $device = $this->nextId('devices', $tenant);
            $a->query('INSERT INTO devices(tenant_id,id,installation_id,label) VALUES(?,?,?,?)',
                $tenant, $device, $id, $values['label']);
        } else {
            Accounts::check($device > 0, 'Bitte für eine weitere Wärmepumpe eine neue Anlage anlegen.');
            Accounts::check($a->query('SELECT id FROM installations WHERE tenant_id=? AND id=? FOR UPDATE',
                $tenant, $id)->fetchColumn());
            $revision = (int) $a->query('SELECT revision FROM installation_revisions
                WHERE tenant_id=? AND installation_id=? ORDER BY revision DESC LIMIT 1 FOR UPDATE', $tenant, $id)->fetchColumn();
            Accounts::check($revision === (int) $input['revision'], 'Die Anlage wurde inzwischen geändert. Bitte den aktuellen Stand prüfen.');
            $a->query('UPDATE installations SET name=?,tz_name=? WHERE tenant_id=? AND id=?',
                $values['name'], $values['timezone'], $tenant, $id);
            Accounts::check($a->query('SELECT id FROM devices WHERE tenant_id=? AND installation_id=? AND id=? FOR UPDATE',
                $tenant, $id, $device)->fetchColumn(), 'Gerät und Anlage passen nicht zusammen.');
            $a->query('UPDATE devices SET label=? WHERE tenant_id=? AND installation_id=? AND id=?',
                $values['label'], $tenant, $id, $device);
        }
        $a->query('INSERT INTO installation_revisions(tenant_id,installation_id,revision,device_id,actor_id,origin,snapshot)
            VALUES(?,?,?,?,?,?,?)', $tenant, $id, $revision + 1, $device, $this->actor, $origin,
            json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $id;
    }

    private function nextId(string $table, int $tenant): int {
        Accounts::check(in_array($table, ['installations', 'devices'], true));
        $current = $this->store->query("SELECT id FROM $table WHERE tenant_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE",
            $tenant)->fetchColumn();
        $deleted = $this->store->query("SELECT MAX(CAST(SUBSTRING_INDEX(object_ref, ':', ?) AS UNSIGNED))
            FROM audit_log WHERE tenant_id=? AND action_key='delete_installation'",
            $table === 'installations' ? 1 : -1, $tenant)->fetchColumn();
        return 1 + max((int) $current, (int) $deleted);
    }
}
