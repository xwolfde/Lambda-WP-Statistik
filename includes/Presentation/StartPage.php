<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Presentation;

use Xwolf\Lambda\Config;

final class StartPage {
    public function __construct(private readonly Config $config) {
    }

    public function render(bool $databaseConnected): void {
        $config = $this->config;
        $checks = ['PHP ab ' . $config->minimumPhp => $config->supportsPhp(PHP_VERSION)];
        foreach (Config::EXTENSIONS as $extension => $label) {
            $checks[$label] = extension_loaded($extension);
        }
        require Config::TEMPLATE_DIR . '/start.php';
    }

    private function escape(string $value): string {
        return \Xwolf\Lambda\HttpGuard::html($value);
    }
}
