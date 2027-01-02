<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DomainException;
use PDO;

use PragmaRX\Google2FA\Google2FA;

final class Factors {
    private Google2FA $otp;

    public function __construct(private Accounts $accounts, private Config $config) {
        $this->otp = new Google2FA();
    }

    public static function trusted(string $address, string $networks): bool {
        $ip = @inet_pton($address);
        if (!$ip) {
            return false;
        }
        foreach (explode(',', $networks) as $entry) {
            $parts = explode('/', trim($entry), 2);
            $network = @inet_pton($parts[0]);
            $bits = $parts[1] ?? (string) (strlen($ip) * 8);
            if (!$network || strlen($ip) !== strlen($network) || !ctype_digit($bits) || (int) $bits > strlen($ip) * 8) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;
            if (substr($ip, 0, $bytes) === substr($network, 0, $bytes)
                && (!$rest || (ord($ip[$bytes] ^ $network[$bytes]) >> (8 - $rest)) === 0)) {
                return true;
            }
        }
        return false;
    }

    public function seal(string $secret): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $nonce . sodium_crypto_secretbox($secret, $nonce, $this->config->authKey);
    }

    public function open(string $box): string {
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $secret = sodium_crypto_secretbox_open(substr($box, $n), substr($box, 0, $n), $this->config->authKey);
        Accounts::check($secret !== false, 'Schlüsselkonfiguration prüfen.');
        return $secret;
    }

    public function begin(): string {
        return $this->seal($this->otp->generateSecretKey(32));
    }

    /** Caller locks the account until commit. */
    public function verify(array $user, string $code): bool {
        if (preg_match('/^\d{6}$/D', $code)) {
            $step = $this->otp->verifyKeyNewer($this->open($user['totp_ciphertext']), $code, $user['last_step'], 1);
            if (!$step) {
                return false;
            }
            return $this->accounts->query('UPDATE users SET last_step=? WHERE id=? AND last_step<?',
                $step, $user['id'], $step)->rowCount() === 1;
        }
        return $this->accounts->query('DELETE FROM user_recovery_codes WHERE user_id=? AND code_hash=?',
            $user['id'], hash('sha256', $code, true))->rowCount() === 1;
    }

    public function activate(int $id, string $box, string $code): array {
        $step = preg_match('/^\d{6}$/D', $code) ? $this->otp->verifyKeyNewer($this->open($box), $code, 0, 1) : false;
        Accounts::check($step, 'TOTP-Code ungültig. Bitte Uhrzeit prüfen.');
        $this->accounts->query('UPDATE users SET totp_ciphertext=?,last_step=? WHERE id=?', $box, $step, $id);
        $this->accounts->query('DELETE FROM user_sessions WHERE user_id=?', $id);
        $this->accounts->query('DELETE FROM user_recovery_codes WHERE user_id=?', $id);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = $value = bin2hex(random_bytes(12));
            $this->accounts->query('INSERT INTO user_recovery_codes VALUES(?,?)', $id, hash('sha256', $value, true));
        }
        $this->accounts->event('totp', $id);
        return $codes;
    }
}

