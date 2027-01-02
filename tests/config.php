<?php

declare(strict_types=1);

use Xwolf\Lambda\Config;
use Xwolf\Lambda\Database;
use Xwolf\Lambda\DatabaseException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/autoload.php';

function expectConfig(bool $success, string $test): void {
    if (!$success) {
        throw new RuntimeException($test);
    }
}

foreach (['DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE', 'DB_HOST', 'DB_PORT', 'APP_TIMEZONE', 'APP_ENV', 'APP_DEBUG'] as $name) {
    putenv($name);
}
$path = __DIR__ . '/.env-test-' . bin2hex(random_bytes(8));
try {
    $sample = <<<'ENV'
    APP_ENV=local
    APP_DEBUG=false
    APP_TIMEZONE=Europe/Berlin
    DB_HOST=localhost
    DB_PORT=3307
    DB_DATABASE=test
    DB_USERNAME=demo # comment
    DB_PASSWORD=' #cash=$x;yes '
    ENV;
    file_put_contents($path, "\xEF\xBB\xBF" . $sample);
    $config = Config::load($path);
    expectConfig($config->databaseUser === 'demo' && $config->databasePort === 3307, 'DB settings');
    expectConfig($config->databasePassword() === ' #cash=$x;yes ', 'Literal password');
    expectConfig($config->timezone === 'Europe/Berlin' && !$config->debug, 'Timezone and debug');
    putenv('DB_PORT=3310');
    expectConfig(Config::load($path)->databasePort === 3310, 'Environment overrides file');
    putenv('DB_PORT');
    foreach (['DB_PORT=0', 'DB_PORT=65536', 'DB_HOST=db;port=1', 'APP_DEBUG=maybe',
        'APP_TIMEZONE=unknown', 'DB_PASSWORD="open', 'DB_USERNAME=demo', 'bad line'] as $invalid) {
        file_put_contents($path, $invalid);
        try {
            Config::load($path);
        } catch (RuntimeException) {
            continue;
        }
        throw new RuntimeException('Invalid configuration accepted.');
    }
    $database = new Database(Config::load(__DIR__ . '/bootstrap.env'));
    try {
        $database->connect();
        throw new RuntimeException('Missing credentials accepted.');
    } catch (DatabaseException $error) {
        expectConfig(str_contains($error->getMessage(), 'nicht eingerichtet'), 'Missing credentials');
    }
} finally {
    if (is_file($path)) {
        unlink($path);
    }
}
echo "Konfigurationstests bestanden.\n";
