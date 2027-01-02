<?php

declare(strict_types=1);

// PHP's local server does not process .htaccess. Never fall back to serving the checkout.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
if ($path === '/' || $path === '/index.php') {
    require dirname(__DIR__) . '/index.php';
    return;
}

$_GET['static'] = substr($path, 1);
require dirname(__DIR__) . '/index.php';
