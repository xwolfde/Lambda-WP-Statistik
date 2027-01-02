<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

final class LoginLimit {
    private string $key;

    public function __construct(private Accounts $store, string $address) {
        $this->key = hash('sha256', 'ip:' . $address, true);
    }

    /** Check before opening sessions, including on requests for public assets. */
    public function blocked(): bool {
        try {
            $remaining = $this->store->query('SELECT CEIL(TIMESTAMPDIFF(MICROSECOND, NOW(6), blocked_until) / 1000000)
                FROM login_ip_failures WHERE ip_hash=? AND blocked_until>NOW(6) LIMIT 1', $this->key)->fetchColumn();
        } catch (\PDOException $error) {
            if (($error->errorInfo[1] ?? 0) !== 1146) {
                throw $error;
            }
            $installer = new Installer($this->store);
            if ($installer->installed()) {
                $installer->ensureLoginLimit();
            }
            return false;
        }
        if (!$remaining) {
            return false;
        }
        http_response_code(429);
        header('Retry-After: ' . (int) $remaining);
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Zu viele fehlgeschlagene Anmeldungen. Diese IP-Adresse ist noch für '
            . (int) ceil($remaining / 60) . ' Minute(n) gesperrt.';
        return true;
    }

    /** Login writes are serialized by the authentication lock. Keep the block for a full hour from failure ten. */
    public function failed(): void {
        $this->store->query('INSERT INTO login_ip_failures(ip_hash, attempted, blocked_until)
            SELECT ?, NOW(6), IF(COUNT(*) >= 9, NOW(6) + INTERVAL 1 HOUR, NULL)
            FROM login_ip_failures WHERE ip_hash=? AND attempted > NOW(6) - INTERVAL 1 HOUR',
            $this->key, $this->key);
        $this->purge();
    }

    public function reset(): void {
        $this->store->query('DELETE FROM login_ip_failures WHERE ip_hash=?', $this->key);
        $this->store->query('DELETE FROM login_attempts WHERE bucket=?', $this->key);
        $this->purge();
    }

    private function purge(): void {
        $this->store->query('DELETE FROM login_ip_failures WHERE attempted <= NOW(6) - INTERVAL 1 HOUR LIMIT 500');
    }
}
