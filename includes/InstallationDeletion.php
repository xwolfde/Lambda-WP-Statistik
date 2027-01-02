<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use PDO;

final class InstallationDeletion {
    private const DEVICE_TABLES = [
        'operating_events', 'hourly_metrics', 'aggregation_state', 'configuration_history',
        'source_ranges', 'import_issues', 'imports', 'measurement_series', 'data_sources',
    ];

    public function __construct(private Accounts $store, private Config $config) {
    }

    /** The caller holds the admin write lock and commits before clearing the archive. */
    public function remove(array $actor, array $input): ArchiveDeletion {
        $a = $this->store;
        $tenant = (int) $input['tenant'];
        $id = (int) $input['installation'];
        Accounts::check($a->db->inTransaction() && ctype_digit($input['installation']) && ctype_digit($input['revision']));
        $name = $a->query("SELECT i.name FROM installations i
            JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
            WHERE i.tenant_id=? AND i.id=? AND m.user_id=? AND m.active AND m.role_key='admin' FOR UPDATE",
            $tenant, $id, $actor['id'])->fetchColumn();
        Accounts::check($name !== false, 'Anlage nicht gefunden oder keine Berechtigung zum Löschen.');
        Accounts::check(($input['confirm'] ?? '') === 'yes' && $input['confirm_name'] === $name,
            'Bitte den Anlagennamen exakt eingeben und die Löschung bestätigen.');
        $revision = $a->query('SELECT MAX(revision) FROM installation_revisions WHERE tenant_id=? AND installation_id=?',
            $tenant, $id)->fetchColumn();
        Accounts::check((int) $revision === (int) $input['revision'], 'Die Anlage wurde inzwischen geändert. Bitte erneut prüfen.');
        $devices = $a->query('SELECT id FROM devices WHERE tenant_id=? AND installation_id=? FOR UPDATE',
            $tenant, $id)->fetchAll(PDO::FETCH_COLUMN);
        $keys = $a->query('SELECT i.archive_key FROM imports i JOIN devices d ON d.tenant_id=i.tenant_id AND d.id=i.device_id
            WHERE d.tenant_id=? AND d.installation_id=? FOR UPDATE', $tenant, $id)->fetchAll(PDO::FETCH_COLUMN);
        $archive = new ArchiveDeletion(new TrendImports($a, $actor['id'], $this->config), $tenant, $keys);

        $this->removeWidgets($tenant, $id);
        foreach ($devices as $device) {
            foreach (self::DEVICE_TABLES as $table) {
                $a->query("DELETE FROM $table WHERE tenant_id=? AND device_id=?", $tenant, $device);
            }
        }
        $a->query('DELETE FROM installation_revisions WHERE tenant_id=? AND installation_id=?', $tenant, $id);
        $a->query('DELETE FROM devices WHERE tenant_id=? AND installation_id=?', $tenant, $id);
        $a->query('DELETE FROM installations WHERE tenant_id=? AND id=?', $tenant, $id);

        // Reserve deleted IDs so old forms and import links cannot target replacement devices.
        $event = 1 + (int) $a->query('SELECT MAX(id) FROM audit_log WHERE tenant_id=?', $tenant)->fetchColumn();
        $a->query("INSERT INTO audit_log(tenant_id,id,actor_id,action_key,occurred_utc,object_ref)
            VALUES(?,?,?,'delete_installation',UTC_TIMESTAMP(),?)",
            $tenant, $event, $actor['id'], $id . ':' . max($devices ?: [0]));
        return $archive;
    }

    private function removeWidgets(int $tenant, int $id): void {
        $a = $this->store;
        $views = $a->query('SELECT DISTINCT w.dashboard_id FROM dashboard_widgets w
            JOIN devices d ON d.tenant_id=w.tenant_id AND d.id=w.device_id
            WHERE d.tenant_id=? AND d.installation_id=?', $tenant, $id)->fetchAll(PDO::FETCH_COLUMN);
        $a->query('DELETE w FROM dashboard_widgets w JOIN devices d ON d.tenant_id=w.tenant_id AND d.id=w.device_id
            WHERE d.tenant_id=? AND d.installation_id=?', $tenant, $id);
        foreach ($views as $view) {
            $a->query('DELETE FROM publications WHERE tenant_id=? AND dashboard_id=?', $tenant, $view);
            if ($a->query('SELECT 1 FROM dashboard_widgets WHERE tenant_id=? AND dashboard_id=? LIMIT 1', $tenant, $view)->fetchColumn()) {
                $a->query('UPDATE dashboards SET revision=revision+1 WHERE tenant_id=? AND id=?', $tenant, $view);
            } else {
                $a->query('DELETE FROM dashboards WHERE tenant_id=? AND id=?', $tenant, $view);
            }
        }
    }
}
