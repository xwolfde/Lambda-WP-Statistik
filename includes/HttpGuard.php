<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Shared HTTP boundary. Resource permissions remain with the domain services. */
final class HttpGuard {
    public static function headers(string $nonce): void {
        header_remove('X-Powered-By');
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }

    public static function status(array $server, array $query, array $form, array $files): int {
        $method = $server['REQUEST_METHOD'] ?? '';
        if (!in_array($method, ['GET','HEAD','POST'], true)) {
            return 405;
        }
        if ($method === 'POST') {
            if (in_array($server['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true)) {
                return 403;
            }
            $type = strtolower(trim(explode(';', $server['CONTENT_TYPE'] ?? '', 2)[0]));
            if (!in_array($type, ['application/x-www-form-urlencoded','multipart/form-data'], true)) {
                return 415;
            }
            if (!self::fields($form) || empty($form['action'])
                || isset($query['static']) || isset($query['asset'])) {
                return 400;
            }
            $upload = match ($form['action']) {
                'upload_logs' => 'logs',
                'upload_oszi' => 'oszi',
                'upload_diagram' => 'diagram',
                'import_installation' => 'installation_file',
                'save_website' => 'logo',
                default => null,
            };
            if ($files && (array_keys($files) !== [$upload] || !is_int($files[$upload]['error'] ?? null))) {
                return 400;
            }
        } elseif ($form || $files) {
            return 400;
        }
        foreach (['range','curves'] as $name) {
            if (isset($query[$name])) {
                if (!is_array($query[$name]) || !self::fields($query[$name])) {
                    return 400;
                }
                unset($query[$name]);
            }
        }
        return self::fields($query) ? 200 : 400;
    }

    private static function fields(array $values): bool {
        foreach ($values as $key => $value) {
            if (!is_string($value) || str_contains($value, "\0") || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', (string) $key)) {
                return false;
            }
        }
        return true;
    }

    public static function csrf(mixed $token): bool {
        return is_string($token) && $token !== '' && is_string($_SESSION['csrf'] ?? null)
            && hash_equals($_SESSION['csrf'], $token);
    }

    public static function upload(array $file, int $limit): bool {
        return ($file['error'] ?? null) === UPLOAD_ERR_OK && is_string($file['name'] ?? null)
            && is_string($file['tmp_name'] ?? null) && is_int($file['size'] ?? null)
            && $file['size'] > 0 && $file['size'] <= $limit && is_uploaded_file($file['tmp_name'])
            && filesize($file['tmp_name']) === $file['size'];
    }

    public static function html(string|int $value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
