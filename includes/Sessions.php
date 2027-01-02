<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DomainException;
use PDO;

final class Sessions {
    private array $options;

    public function __construct(private Accounts $accounts, public readonly bool $trusted) {
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        if (!$secure && !in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1','::1'], true)) {
            throw new DatabaseException('Für die Anmeldung ist HTTPS erforderlich.');
        }
        $this->options = ['path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'];
        if (isset($_COOKIE['lambda_keep']) && (!is_string($_COOKIE['lambda_keep'])
            || !preg_match('/^[a-f0-9]{64}$/D', $_COOKIE['lambda_keep']))) {
            unset($_COOKIE['lambda_keep']);
        }
        session_name('lambda_sid');
        session_set_cookie_params($this->options);
        if (!session_start(['use_cookies' => 1, 'use_strict_mode' => 1, 'use_only_cookies' => 1, 'gc_maxlifetime' => 43200])) {
            throw new \RuntimeException('Session');
        }
        header('Cache-Control: no-store');
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function rotate(): void {
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Session');
        }
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public function clear(): void {
        $_SESSION = [];
        self::rotate();
        setcookie('lambda_keep', '', $this->options + ['expires' => 1]);
    }

    public function issue(int $id, bool $restricted, int $until = 0): void {
        $this->clear();
        $_SESSION['token'] = bin2hex(random_bytes(32));
        $this->accounts->query('INSERT INTO user_sessions(user_id,token_hash,trusted_only) VALUES(?,?,?)',
            $id, hash('sha256', $_SESSION['token'], true), (int) $restricted);
        if ($until > time()) {
            $token = bin2hex(random_bytes(32));
            $this->accounts->query('INSERT INTO user_tokens VALUES(?,?,FROM_UNIXTIME(?))',
                $this->accounts->db->lastInsertId(), hash('sha256', $token, true), $until);
            setcookie('lambda_keep', $token, $this->options + ['expires' => $until]);
        }
        $this->accounts->query('UPDATE users SET last_login_utc=NOW() WHERE id=?', $id);
        $this->accounts->event($restricted ? 'login_network' : 'login', $id);
    }

    public function current(): ?array {
        $sql = 'SELECT u.*,s.id AS sid,s.trusted_only FROM users u JOIN user_sessions s ON s.user_id=u.id ';
        if (isset($_SESSION['token'])) {
            $user = $this->accounts->query($sql . 'WHERE u.enabled AND s.token_hash=? AND s.touched>NOW()-INTERVAL 1 HOUR
                AND s.started>NOW()-INTERVAL 12 HOUR FOR UPDATE', hash('sha256', $_SESSION['token'], true))->fetch();
            if ($user && (!$user['trusted_only'] || $this->trusted)) {
                $this->accounts->query('UPDATE user_sessions SET touched=NOW() WHERE id=?', $user['sid']);
                return $user;
            }
        }
        if (isset($_COOKIE['lambda_keep'])) {
            $row = $this->accounts->query('SELECT s.*, UNIX_TIMESTAMP(t.expires) AS until_ts FROM user_sessions s
                JOIN user_tokens t ON t.session_id=s.id JOIN users u ON u.id=s.user_id
                WHERE u.enabled AND t.token_hash=? AND t.expires>NOW() FOR UPDATE',
                hash('sha256', $_COOKIE['lambda_keep'], true))->fetch();
            if ($row && (!$row['trusted_only'] || $this->trusted)) {
                $this->accounts->query('DELETE FROM user_sessions WHERE id=?', $row['id']);
                $this->issue($row['user_id'], (bool) $row['trusted_only'], $row['until_ts']);
                unset($_COOKIE['lambda_keep']);
                return $this->current();
            }
        }
        if (isset($_SESSION['token']) || isset($_COOKIE['lambda_keep'])) {
            $this->clear();
        }
        return null;
    }
}
