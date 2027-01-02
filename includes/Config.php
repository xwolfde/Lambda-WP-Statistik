<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use RuntimeException;

// Keep bootstrap syntax compatible with older PHP until the version check runs.
final class Config {
    public const DATABASE_BUDGET = 500000000;
    public const WEB_BUDGET = 50000000000;
    public const ROOT = __DIR__ . '/..';
    public const TEMPLATE_DIR = self::ROOT . '/templates';
    public const LANGUAGE = 'de';
    private const DEFAULTS = [
        'AUTH_KEY' => '',
        'IMPORT_ARCHIVE_DIR' => '',
        'INSTALL_TOKEN' => '',
        'AUTH_TRUSTED_NETWORKS' => '',
        'AUTH_AUDIT_DAYS' => '90',
        'PUBLIC_URL' => '',
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => 'UTC',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => '',
        'DB_USERNAME' => '',
        'DB_PASSWORD' => '',
    ];
    public const EXTENSIONS = [
        'pdo_mysql' => 'MySQL-Treiber (PDO)',
        'zlib' => 'gzip-Archiv',
        'mbstring' => 'Mehrbyte-Zeichen',
        'intl' => 'Regionale Formate',
        'fileinfo' => 'Dateityperkennung',
        'sodium' => 'Verschlüsselung (Sodium)',
    ];

    public readonly string $publicUrl;
    public readonly string $title;
    public readonly string $archiveDir;
    public readonly bool $localArchive;
    public readonly string $version;
    public readonly string $minimumPhp;
    public readonly string $minimumMysql;
    public readonly string $stylesheet;
    public readonly string $javascript;
    public readonly string $environment;
    public readonly bool $debug;
    public readonly string $timezone;
    public readonly string $databaseHost;
    public readonly int $databasePort;
    public readonly string $databaseName;
    public readonly string $databaseUser;
    private readonly string $databasePassword;
    public readonly string $authKey;
    public readonly string $installToken;
    public readonly string $networks;
    public readonly int $auditDays;

    private function __construct(array $package, #[\SensitiveParameter] array $values) {
        $this->publicUrl = $values['PUBLIC_URL'];
        $this->authKey = base64_decode($values['AUTH_KEY'], true) ?: '';
        $this->installToken = $values['INSTALL_TOKEN'];
        $this->networks = $values['AUTH_TRUSTED_NETWORKS'];
        $this->auditDays = max(1, min(3650, (int) $values['AUTH_AUDIT_DAYS']));
        $this->title = $package['title'];
        $this->version = $package['version'];
        $this->minimumPhp = self::minimumVersion($package['required']['php']);
        $this->minimumMysql = self::minimumVersion($package['required']['mysql']);
        $this->stylesheet = self::asset($package['target']['css'], 'css');
        $this->javascript = self::asset($package['target']['js'], 'js');
        $this->environment = $values['APP_ENV'];
        $archive = $values['IMPORT_ARCHIVE_DIR'] === '' ? '.trendlogs' : $values['IMPORT_ARCHIVE_DIR'];
        $this->localArchive = !preg_match('~^(?:[A-Za-z]:)?[/\\\\]~', $archive);
        if ($this->localArchive) {
            // Only a dedicated direct child of the application may be used.
            if (!preg_match('/^\.?[a-zA-Z0-9_-][a-zA-Z0-9_.-]{0,126}(?<!\.)$/D', $archive)
                || in_array(strtolower($archive), ['assets','build','docs','includes','node_modules',
                    'private','scripts','src','templates','tests','vendor','.git','.env','.htaccess'], true)) {
                throw new RuntimeException('Ungültiger Archivordner.');
            }
            $archive = dirname(__DIR__) . '/' . $archive;
        }
        $this->archiveDir = $archive;
        $debug = filter_var($values['APP_DEBUG'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($debug === null || !in_array($values['APP_TIMEZONE'], timezone_identifiers_list(), true)) {
            throw new RuntimeException('APP_DEBUG oder APP_TIMEZONE ungültig.');
        }
        $this->debug = $debug;
        $this->timezone = $values['APP_TIMEZONE'];
        $this->databaseHost = $values['DB_HOST'];
        $this->databaseName = $values['DB_DATABASE'];
        $this->databaseUser = $values['DB_USERNAME'];
        $this->databasePassword = $values['DB_PASSWORD'];
        $port = filter_var($values['DB_PORT'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false || $this->databaseHost === ''
            || preg_match('/[;\s\x00-\x1f]/', $this->databaseHost)
            || preg_match('/[;\x00-\x1f]/', $this->databaseName)) {
            throw new RuntimeException('Ungültige Datenbankparameter.');
        }
        $this->databasePort = $port;
        if (($this->databaseUser !== '' && $this->databaseName === '')
            || ($this->databaseUser === '' && $this->databasePassword !== '')) {
            throw new RuntimeException('Unvollständige Datenbankkonfiguration.');
        }
    }

    public static function load(?string $envFile = null): self {
        $json = file_get_contents(self::ROOT . '/package.json');
        if ($json === false) {
            throw new RuntimeException('Paketinformationen fehlen.');
        }
        $envFile ??= getenv('LAMBDA_ENV_FILE') ?: null;
        if ($envFile !== null && !is_file($envFile)) {
            throw new RuntimeException('Konfigurierte Umgebungsdatei fehlt.');
        }
        return new self(
            json_decode($json, true, 32, JSON_THROW_ON_ERROR),
            Environment::read($envFile ?? self::ROOT . '/.env', self::DEFAULTS)
        );
    }

    public function databasePassword(): string {
        return $this->databasePassword;
    }

    public function __debugInfo(): array {
        return ['title' => $this->title, 'version' => $this->version];
    }

    private static function minimumVersion(string $constraint): string {
        if (!preg_match('/^>=(\d+\.\d+\.\d+)$/D', $constraint, $matches)) {
            throw new RuntimeException('Ungültige Mindestversion.');
        }
        return $matches[1];
    }

    private static function asset(string $directory, string $extension): string {
        $file = rtrim($directory, '/') . '/app.' . $extension;
        $path = self::ROOT . '/' . $file;
        return $file . '?v=' . (is_file($path) ? filemtime($path) : '0');
    }

    public function supportsPhp(string $version): bool {
        return version_compare($version, $this->minimumPhp, '>=');
    }

    /** Compare the server version, never the PHP client library version. */
    public function supportsMysql(string $serverVersion): bool {
        return stripos($serverVersion, 'mariadb') === false
            && preg_match('/^(\d+\.\d+\.\d+)(?:[-+ ].*)?$/D', $serverVersion, $matches) === 1
            && version_compare($matches[1], $this->minimumMysql, '>=');
    }
}
