<?php

declare(strict_types=1);

use Xwolf\Lambda\Config;
use Xwolf\Lambda\DatabaseException;
use Xwolf\Lambda\Main;
use Xwolf\Lambda\HttpGuard;

define('XLS_SCRIPT_NONCE', base64_encode(random_bytes(18)));
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
}

try {
    require_once __DIR__ . '/includes/autoload.php';
    if (PHP_SAPI !== 'cli') {
        HttpGuard::headers(XLS_SCRIPT_NONCE);
    }
    $config = Config::load();
    if (!$config->supportsPhp(PHP_VERSION)) {
        http_response_code(500);
        echo 'xwolf Lambda Statistik benötigt PHP ab ' . HttpGuard::html($config->minimumPhp) . '.';
        exit(1);
    }

    date_default_timezone_set($config->timezone);
    (new Main($config))->run();
} catch (DatabaseException $error) {
    http_response_code(503);
    echo \Xwolf\Lambda\HttpGuard::html($error->getMessage());
    exit(1);
} catch (Throwable $error) {
    error_log('xwolf Lambda Statistik: Start fehlgeschlagen (' . get_class($error) . ').');
    http_response_code(500);
    echo 'Die Anwendung konnte nicht gestartet werden. Bitte die Installation prüfen.';
    exit(1);
}
