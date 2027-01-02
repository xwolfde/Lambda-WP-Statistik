<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Remove only the authenticated owner and exclusively held areas. */
final class AccountDeletion {
    public function __construct(private Accounts $store, private Config $config) {
    }

    public static function valid(?array $approval, array $user): bool {
        return $approval && $approval['id'] === $user['id'] && $approval['sid'] === $user['sid']
            && $approval['expires'] > time();
    }

    /** Caller holds the session and user lock. Rebuild the scope on final confirmation. */
    public function scope(array $user): array {
        $a = $this->store;
        $id = $user['id'];
        Accounts::check($a->db->inTransaction() && $a->query('SELECT id FROM users
            WHERE id=? AND enabled AND NOT system_admin FOR UPDATE', $id)->fetchColumn(),
            'Keine Berechtigung zur Kontolöschung.');
        $areas = $a->query("SELECT t.id,t.name FROM tenants t JOIN tenant_memberships m ON m.tenant_id=t.id
            WHERE m.user_id=? AND m.active AND m.role_key='admin' ORDER BY t.id FOR UPDATE", $id)->fetchAll(\PDO::FETCH_KEY_PAIR);
        Accounts::check($areas, 'Keine Berechtigung zur Kontolöschung.');
        $blocked = 'Bei geteilten oder früheren Zuordnungen muss der Plattform-Admin zuerst die Datenbereiche prüfen.';
        Accounts::check(count($areas) === (int) $a->query('SELECT COUNT(*) FROM tenant_memberships WHERE user_id=?', $id)->fetchColumn(), $blocked);
        $scope = [];
        foreach ($areas as $tenant => $name) {
            Accounts::check(!$a->query('SELECT 1 FROM tenant_memberships WHERE tenant_id=? AND user_id<>? FOR UPDATE',
                $tenant, $id)->fetchColumn(), $blocked);
            $plants = $a->query('SELECT id,name FROM installations WHERE tenant_id=? ORDER BY id FOR UPDATE',
                $tenant)->fetchAll(\PDO::FETCH_KEY_PAIR);
            $logs = $a->query('SELECT COUNT(*) FROM imports WHERE tenant_id=?', $tenant)->fetchColumn();
            $guests = $a->query('SELECT COUNT(*) FROM guest_access WHERE tenant_id=?', $tenant)->fetchColumn();
            $scope[$tenant] = compact('name','plants','logs','guests');
        }
        return $scope;
    }

    public function remove(array $user, array $scope, array $input): array {
        Accounts::check(($input['confirm'] ?? '') === 'yes' && ($input['confirm_name'] ?? '') === $user['username'],
            'Bitte deinen Benutzernamen exakt eingeben und die endgültige Löschung bestätigen.');
        Accounts::check($this->scope($user) === $scope, 'Die Zuordnungen haben sich geändert. Bitte erneut anmelden.');
        $a = $this->store;
        $id = $user['id'];
        $archives = [];
        $removal = new TenantDeletion($a, $this->config);
        foreach ($scope as $tenant => $area) {
            Accounts::check(!$area['plants'] || ($input['confirm_plants'] ?? '') === 'yes',
                'Bitte die Löschung der Anlagen, Messdaten und Archivdateien zusätzlich bestätigen.');
            $archives[] = $removal->removeExclusive($id, $tenant);
        }
        foreach (['user_sessions','user_recovery_codes','user_preferences'] as $table) {
            $a->query("DELETE FROM $table WHERE user_id=?", $id);
        }
        Accounts::check($a->query('DELETE FROM users WHERE id=? AND NOT system_admin', $id)->rowCount() === 1);
        $a->event('delete_account', $id);
        return $archives;
    }
}
