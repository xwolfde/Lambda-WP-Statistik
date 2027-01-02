<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use Xwolf\Lambda\Presentation\StartPage;

final class Main {
    private readonly Database $database;

    public function __construct(private readonly Config $config) {
        $this->database = new Database($config);
    }

    public function run(): void {
        $configured = $this->config->databaseUser !== '';
        if ($configured) {
            $accounts = new Accounts($this->database->connect());
            $limit = new LoginLimit($accounts, $_SERVER['REMOTE_ADDR']);
            if ($limit->blocked()) {
                return;
            }
        }
        if (PHP_SAPI !== 'cli') {
            $status = HttpGuard::status($_SERVER, $_GET, $_POST, $_FILES);
            if ($status !== 200) {
                if ($status === 405) {
                    header('Allow: GET, HEAD, POST');
                }
                http_response_code($status);
                echo 'Anfrage nicht zulässig.';
                return;
            }
        }
        if (isset($_GET['static'])) {
            $this->asset($_GET['static']);
            return;
        }
        if ($configured) {
            if (($_GET['asset'] ?? '') === 'logo') {
                (new SiteSettings($accounts))->serveLogo();
                return;
            }
            $autoload = Config::ROOT . '/vendor/autoload.php';
            if (is_file($autoload) && strlen($this->config->authKey) === 32
                && in_array('argon2id', password_algos(), true)
                && !array_diff(array_keys(Config::EXTENSIONS), get_loaded_extensions())) {
                require_once $autoload;
                (new Authentication($accounts, $this->config, $limit))->run();
                return;
            }
        }
        (new StartPage($this->config))->render($configured);
    }

    private function asset(mixed $path): void {
        if (!is_string($path) || !preg_match('~^(?:assets/logo\.png|build/css/[A-Za-z0-9_-]+\.css|build/js/[A-Za-z0-9_-]+\.js)$~D', $path)
            || !is_file(Config::ROOT . '/' . $path)) {
            http_response_code(404);
            return;
        }
        $type = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'css' => 'text/css',
            'js' => 'text/javascript',
            'png' => 'image/png',
        };
        header('Content-Type: ' . $type);
        if ($type === 'text/css') {
            // Always revalidate through the IP check, even for versioned URLs.
            $etag = 'W/"' . hash_file('sha256', Config::ROOT . '/' . $path) . '"';
            header('Cache-Control: private, no-cache');
            header('ETag: ' . $etag);
            if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
                && ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
                http_response_code(304);
                return;
            }
        } else {
            header('Cache-Control: no-store');
        }
        readfile(Config::ROOT . '/' . $path);
    }
}
