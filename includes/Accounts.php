<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DomainException;
use PDO;

final class Accounts {
    public function __construct(public readonly PDO $db) {
    }

    public function query(string $sql, mixed ...$args): \PDOStatement {
        $statement = $this->db->prepare($sql);
        $statement->execute($args);
        return $statement;
    }

    public function event(string $action, ?int $actor = null, ?int $target = null, ?int $tenant = null): void {
        $this->query('INSERT INTO security_events(action_key,actor_id,target_id,tenant_id) VALUES(?,?,?,?)',
            $action, $actor, $target, $tenant);
    }

    public static function check(mixed $ok, string $message = 'Diese Aktion ist nicht möglich.'): void {
        if (!$ok) {
            throw new DomainException($message);
        }
    }

    public static function password(#[\SensitiveParameter] string $password): string {
        self::check(mb_check_encoding($password) && mb_strlen($password) >= 12 && mb_strlen($password) <= 128,
            'Das Passwort muss 12 bis 128 Zeichen lang sein.');
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function email(string $email): string {
        self::check(strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL), 'Gültige E-Mail-Adresse erforderlich.');
        return $email;
    }

    public function create(string $name, string $email, #[\SensitiveParameter] string $password, bool $system = false): int {
        self::check(preg_match('/^[a-zA-Z0-9._-]{1,120}$/D', $name), 'Benutzername ungültig.');
        $this->query('INSERT INTO users(username,email,password_hash,system_admin) VALUES(?,?,?,?)',
            $name, self::email($email), self::password($password), (int) $system);
        $id = (int) $this->db->lastInsertId();
        $this->query('INSERT INTO user_preferences(user_id) VALUES(?)', $id);
        return $id;
    }

    public function reset(int $id, #[\SensitiveParameter] string $password, bool $clearFactor): void {
        $this->query('UPDATE users SET password_hash=?,password_changed_utc=NOW() WHERE id=?', self::password($password), $id);
        if ($clearFactor) {
            $this->query('UPDATE users SET totp_ciphertext=NULL,last_step=0 WHERE id=?', $id);
            $this->query('DELETE FROM user_recovery_codes WHERE user_id=?', $id);
        }
        $this->query('DELETE FROM user_sessions WHERE user_id=?', $id);
    }

    public function tenant(string $name, int $admin): int {
        self::check($name !== '' && mb_strlen($name) <= 120, 'Mandantenname erforderlich (maximal 120 Zeichen).');
        $this->query('INSERT INTO tenants(name) VALUES(?)', $name);
        $id = (int) $this->db->lastInsertId();
        $this->query("INSERT INTO tenant_memberships(tenant_id,user_id,role_key) VALUES(?,?,'admin')", $id, $admin);
        return $id;
    }

    public function ownsPlants(int $user): bool {
        return (bool) $this->query("SELECT 1 FROM tenant_memberships
            WHERE user_id=? AND active AND role_key='admin' LIMIT 1", $user)->fetchColumn();
    }

    /** Administrative writes run under the installation's write lock. */
    public function manage(array $actor, string $action, array $input): void {
        $me = $actor['id'];
        self::check($actor['system_admin']);
        $id = (int) ($input['target'] ?? 0);
        $tenant = null;
        switch ($action) {
            case 'create_owner':
                $id = $this->create(trim($input['username']), trim($input['email']), $input['password']);
                $tenant = $this->tenant(trim($input['name']), $id);
                break;
            case 'tenant':
                self::check($this->query('SELECT id FROM users WHERE id=? AND enabled FOR UPDATE', $id)->fetchColumn());
                self::check($id === $me || !$this->ownsPlants($id), 'Dieses Konto hat schon einen eigenen Bereich.');
                $tenant = $this->tenant(trim($input['name']), $id);
                break;
            case 'remove_legacy':
                $tenant = (int) $input['tenant'];
                self::check(($input['confirm'] ?? '') === 'yes', 'Bitte das Entfernen bestätigen.');
                self::check($this->query("UPDATE tenant_memberships SET active=0 WHERE tenant_id=? AND user_id=?
                    AND active AND role_key IN ('viewer','editor')", $tenant, $id)->rowCount());
                break;
            case 'reset':
            case 'enabled':
                self::check($id !== $me && $this->query('SELECT id FROM users WHERE id=? FOR UPDATE', $id)->fetchColumn());
                if ($action === 'reset') {
                    $this->reset($id, $input['password'], isset($input['clear']));
                } else {
                    $this->query('UPDATE users SET enabled=NOT enabled WHERE id=?', $id);
                    $this->query('DELETE FROM user_sessions WHERE user_id=?', $id);
                }
                $this->query('UPDATE guest_access SET generation=generation+1 WHERE owner_id=?', $id);
                break;
            default:
                throw new DomainException('Diese Verwaltungsaktion ist nicht mehr verfügbar.');
        }
        $this->event($action, $me, $id, $tenant);
    }
}
