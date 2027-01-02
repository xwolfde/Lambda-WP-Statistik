<?php

declare(strict_types=1);

use Xwolf\Lambda\Config;
use Xwolf\Lambda\Presentation\StartPage;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/autoload.php';

function checkBootstrap(bool $passed, string $test): void {
    if (!$passed) {
        throw new RuntimeException($test);
    }
}

// A bootstrap test must never open the developer's configured database.
putenv('LAMBDA_ENV_FILE=' . __DIR__ . '/bootstrap.env');
foreach (['DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE', 'DB_HOST', 'DB_PORT', 'APP_TIMEZONE', 'APP_ENV', 'APP_DEBUG'] as $name) {
    putenv($name);
}
$config = Config::load();
checkBootstrap(class_exists(StartPage::class), 'PSR-4-Unterverzeichnis');
checkBootstrap(!class_exists('Foreign\Lambda\Main'), 'Fremder Namespace');
checkBootstrap(!class_exists('Xwolf\Lambda\Missing'), 'Fehlende Klasse');
checkBootstrap(!$config->supportsPhp('8.4.99'), 'PHP unter Mindestversion');
checkBootstrap($config->supportsPhp('8.5.0'), 'PHP-Mindestversion');
checkBootstrap(!$config->supportsMysql('8.3.99'), 'MySQL unter Mindestversion');
checkBootstrap($config->supportsMysql('8.4.0'), 'MySQL-Mindestversion');
checkBootstrap($config->supportsMysql('8.4.13-commercial'), 'MySQL mit Versionszusatz');
checkBootstrap(!$config->supportsMysql('10.11.0-MariaDB'), 'Abweichendes Datenbanksystem');

ob_start();
require dirname(__DIR__) . '/index.php';
$html = ob_get_clean();
checkBootstrap(str_contains($html, '<script nonce="' . XLS_SCRIPT_NONCE . '">')
    && str_contains($html, 'lambda-theme') && strpos($html, 'lambda-theme') < strpos($html, 'rel="stylesheet"'),
    'Farbmodus vor dem Stylesheet');
foreach ([$config->javascript, $config->stylesheet] as $asset) {
    checkBootstrap(is_file(Config::ROOT . '/' . explode('?', $asset)[0]), 'Asset fehlt: npm run assets:dev');
    checkBootstrap(str_contains($html, $asset), 'Asset nicht eingebunden');
}
checkBootstrap(str_contains($html, 'Systemcheck'), 'Startseite');
checkBootstrap(str_contains($html, 'noch nicht eingerichtet'), 'Start ohne Datenbank');
foreach ([[false, null], [false, 'impressum'], [true, null]] as [$signedIn, $slug]) {
    $siteTitle = 'Testseite';
    ob_start();
    require Config::TEMPLATE_DIR . '/footer.php';
    $footer = ob_get_clean();
    $prefix = $signedIn ? 'Testseite · ' : '';
    checkBootstrap(str_contains($footer, "<span>{$prefix}Version {$config->version}</span>")
        && substr_count($footer, '<a href=') === 3, 'Footer und Informationslinks');
}
echo "Starttests bestanden.\n";
