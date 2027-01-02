<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use PDO;

final class TenantDeletion {
    // Remove dependent records before their parents. Global accounts and security events survive.
    private const TABLES = [
        'publications', 'dashboard_widgets', 'dashboards', 'audit_log',
        'operating_events', 'hourly_metrics', 'aggregation_state', 'configuration_history',
        'source_ranges', 'import_issues', 'imports', 'measurement_series', 'data_sources',
        'installation_revisions', 'devices', 'installations', 'tenant_memberships',
    ];

    public function __construct(private Accounts $store, private Config $config) {
    }

    /** Run under the application's admin write lock and transaction. */
    public function remove(array $actor, array $input): ArchiveDeletion {
        $a = $this->store;
        Accounts::check($actor['system_admin'] && $a->db->inTransaction());
        $tenant = (int) $input['tenant'];
        $name = $a->query('SELECT name FROM tenants WHERE id=? FOR UPDATE', $tenant)->fetchColumn();
        Accounts::check($name !== false, 'Dieser Mandant existiert nicht mehr.');
        Accounts::check(($input['confirm'] ?? '') === 'yes' && $input['confirm_name'] === $name,
            'Zum Löschen bitte den Mandantennamen exakt eingeben und die Löschung bestätigen.');

        return $this->deleteArea($actor['id'], $tenant);
    }

    /** Self-service requires exclusive ownership, including historical memberships. */
    public function removeExclusive(int $owner, int $tenant): ArchiveDeletion {
        $a = $this->store;
        Accounts::check($a->db->inTransaction());
        $members = $a->query('SELECT m.user_id,m.role_key,m.active,u.system_admin FROM tenant_memberships m
            JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? FOR UPDATE', $tenant)->fetchAll();
        Accounts::check(count($members) === 1 && $members[0]['user_id'] === $owner && $members[0]['active']
            && !$members[0]['system_admin'] && $members[0]['role_key'] === 'admin');
        return $this->deleteArea($owner, $tenant);
    }

    private function deleteArea(int $actorId, int $tenant): ArchiveDeletion {
        $a = $this->store;
        // Serialize with imports before taking the archive inventory.
        $a->query('SELECT id FROM installations WHERE tenant_id=? FOR UPDATE', $tenant)->fetchAll();
        $keys = $a->query('SELECT archive_key FROM imports WHERE tenant_id=? FOR UPDATE', $tenant)
            ->fetchAll(PDO::FETCH_COLUMN);
        $archive = new ArchiveDeletion(new TrendImports($a, $actorId, $this->config), $tenant, $keys, true);
        foreach (self::TABLES as $table) {
            $a->query("DELETE FROM $table WHERE tenant_id=?", $tenant);
        }
        $a->query('DELETE FROM tenants WHERE id=?', $tenant);
        $a->event('delete_tenant', $actorId, null, $tenant);
        return $archive;
    }
}
