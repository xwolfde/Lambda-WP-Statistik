<?php

declare(strict_types=1);

use Xwolf\Lambda\Accounts;
use Xwolf\Lambda\Config;
use Xwolf\Lambda\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/autoload.php';

if (($argv[1] ?? '') === 'keys') {
    echo 'AUTH_KEY=' . base64_encode(random_bytes(32)) . PHP_EOL;
    echo 'INSTALL_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;
    exit;
}
if (($argv[1] ?? '') !== 'recover' || empty($argv[2])) {
    fwrite(STDERR, "php scripts/auth.php keys | recover BENUTZERNAME\n");
    exit(1);
}
try {
    $db = (new Database(Config::load()))->connect();
    $accounts = new Accounts($db);
    $db->beginTransaction();
    $id = $accounts->query('SELECT id FROM users WHERE username=? AND system_admin FOR UPDATE', $argv[2])->fetchColumn();
    Accounts::check($id);
    $password = bin2hex(random_bytes(18));
    $accounts->reset($id, $password, true);
    $accounts->query('UPDATE users SET enabled=1 WHERE id=?', $id);
    $accounts->event('cli_recovery', null, $id);
    $db->commit();
    echo 'Neues Passwort (nach TOTP-Einrichtung ändern): ' . $password . PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Wiederherstellung fehlgeschlagen. Konfiguration und Systemkonto prüfen.\n");
    exit(1);
}
