<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use PDO;

final class Installer {
    public function __construct(private Accounts $accounts) {
    }

    public function installed(): bool {
        return $this->accounts->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND table_name='users'")->fetchColumn()
            && $this->accounts->query('SELECT 1 FROM users LIMIT 1')->fetchColumn();
    }

    /** Only initialize fresh databases or the empty pre-login project schema. */
    public function prepare(): void {
        Accounts::check(!$this->installed());
        $tables = $this->accounts->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if ($tables) {
            Accounts::check(in_array('tenant_memberships', $tables)
                && (in_array('hourly_kpis', $tables) || in_array('security_events', $tables))
                && !$this->accounts->query('SELECT 1 FROM tenants LIMIT 1')->fetchColumn(),
                'Bitte eine leere Projektdatenbank verwenden.');
            foreach (['users' => 'email', 'tenant_memberships' => 'active'] as $table => $column) {
                if (!$this->accounts->query("SHOW COLUMNS FROM $table LIKE '$column'")->fetch()) {
                    $this->accounts->db->exec(file_get_contents(Config::ROOT . "/docs/upgrade-$table.sql"));
                }
            }
        }
        $this->createMissing($this->definitions(false), $tables);
    }

    /** Upgrade existing installations before login, outside any transaction. */
    public function ensureLoginLimit(): void {
        $sql = $this->definitions(false)['login_ip_failures'];
        $this->accounts->db->exec(str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $sql));
    }

    /** Run after account commit only. MySQL DDL implicitly commits transactions. */
    public function ensureSiteSchema(): void {
        $definitions = array_intersect_key($this->definitions(false), ['site_pages' => true, 'site_settings' => true])
            + $this->definitions(true);
        $tables = $this->accounts->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if (!array_diff(array_keys($definitions), $tables) && !$this->missingSettings() && !$this->legacyNames()) {
            return;
        }
        Accounts::check($this->accounts->query("SELECT GET_LOCK(SHA2(CONCAT(DATABASE(),'heat_schema'),256),5)")->fetchColumn());
        try {
            $tables = $this->accounts->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('aggregation_state', $tables, true) && array_diff(['hourly_metrics','operating_events'], $tables)) {
                $this->accounts->db->exec('UPDATE aggregation_state SET calc_version=0');
            }
            $this->createMissing($definitions, $tables);
            $obsolete = $this->legacyNames();
            if ($obsolete) {
                // Keep display_name unchanged, even if it is empty.
                $this->accounts->db->exec('ALTER TABLE users DROP COLUMN ' . implode(', DROP COLUMN ', $obsolete));
            }
            foreach ($this->missingSettings() as $column => $definition) {
                $this->accounts->db->exec("ALTER TABLE site_settings ADD COLUMN $column $definition");
            }
        } finally {
            $this->accounts->query("SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(),'heat_schema'),256))");
        }
    }

    private function legacyNames(): array {
        $columns = $this->accounts->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
        return array_intersect(['first_name','last_name'], $columns);
    }

    private function missingSettings(): array {
        $columns = $this->accounts->query('SHOW COLUMNS FROM site_settings')->fetchAll(PDO::FETCH_COLUMN);
        return array_diff_key([
            'scop_max'=>'TINYINT UNSIGNED NOT NULL DEFAULT ' . SiteSettings::DEFAULT_SCOP_MAX,
            'season_days'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 5',
            'default_period'=>"VARCHAR(12) NOT NULL DEFAULT 'month'",
        ], array_flip($columns));
    }

    private function definitions(bool $heat): array {
        $parts = explode('-- BEGIN HEAT PUMP SCHEMA', file_get_contents(Config::ROOT . '/docs/schema.sql'));
        Accounts::check(count($parts) === 2);
        $schema = $parts[(int) $heat];
        $definitions = [];
        $schema = preg_replace('/^--.*$/m', '', $schema);
        foreach (explode(';', $schema) as $statement) {
            if (preg_match('/^\s*CREATE (TABLE|VIEW) (\w+)/', $statement, $match)) {
                $definitions[$match[2]] = $statement;
            }
        }
        Accounts::check($definitions);
        return $definitions;
    }

    private function createMissing(array $definitions, array $tables): void {
        foreach ($definitions as $name => $statement) {
            if (!in_array($name, $tables, true)) {
                $this->accounts->db->exec($statement);
            }
        }
    }
}
