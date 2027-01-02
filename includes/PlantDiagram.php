<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** One private replacement image per installation, independent of metadata revisions. */
final class PlantDiagram {
    public function __construct(private Accounts $store) {
    }

    public static function render(string $name, ?string $token, array $device): void {
        require Config::TEMPLATE_DIR . '/plant-diagram.php';
    }

    public function serve(int $actor, mixed $token): void {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if (is_string($token) && preg_match('/^[a-f0-9]{32}$/D', $token)) {
            $row = $this->store->query('SELECT d.mime_type,d.image_data FROM installation_diagrams d
                JOIN tenant_memberships m ON m.tenant_id=d.tenant_id
                WHERE m.user_id=? AND m.active AND d.token=?', $actor, $token)->fetch();
            if ($row) {
                header('Content-Type: ' . $row['mime_type']);
                echo $row['image_data'];
                return;
            }
        }
        http_response_code(404);
    }

    public function save(int $actor, array $input, ?array $file): int {
        Accounts::check(ctype_digit($input['installation']));
        $tenant = (int) $input['tenant'];
        $id = (int) $input['installation'];
        $current = $this->store->query("SELECT COALESCE(d.token,'') FROM installations i
            JOIN tenant_memberships m ON m.tenant_id=i.tenant_id
            LEFT JOIN installation_diagrams d ON d.tenant_id=i.tenant_id AND d.installation_id=i.id
            WHERE i.tenant_id=? AND i.id=? AND m.user_id=? AND m.active AND m.role_key='admin' FOR UPDATE",
            $tenant, $id, $actor)->fetchColumn();
        Accounts::check($current !== false, 'Keine Berechtigung für dieses Schemabild.');
        Accounts::check($current === $input['diagram_token'], 'Das Schemabild wurde inzwischen geändert. Bitte erneut prüfen.');
        if ($input['action'] === 'reset_diagram') {
            Accounts::check($current !== '');
            $this->store->query('DELETE FROM installation_diagrams WHERE tenant_id=? AND installation_id=?', $tenant, $id);
        } else {
            [$mime, $bytes] = $this->encode($file);
            $token = bin2hex(random_bytes(16));
            if ($current === '') {
                $this->store->query('INSERT INTO installation_diagrams (tenant_id,installation_id,token,mime_type,image_data)
                    VALUES (?,?,?,?,?)', $tenant, $id, $token, $mime, $bytes);
            } else {
                $this->store->query('UPDATE installation_diagrams SET token=?,mime_type=?,image_data=?
                    WHERE tenant_id=? AND installation_id=?', $token, $mime, $bytes, $tenant, $id);
            }
        }
        $this->store->event($input['action'], $actor, null, $tenant);
        return $id;
    }

    private function encode(?array $file): array {
        $message = 'Bitte eine gültige PNG- oder JPEG-Grafik bis 2 MiB und 2560 × 2560 Pixel auswählen.';
        Accounts::check(extension_loaded('gd'), 'Für eigene Schemabilder wird PHP-GD benötigt.');
        Accounts::check(HttpGuard::upload($file, 2097152), $message);
        $size = @getimagesize($file['tmp_name']);
        Accounts::check($size && max($size[0], $size[1]) <= 2560
            && in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true), $message);
        $png = $size[2] === IMAGETYPE_PNG;
        $image = $png ? @imagecreatefrompng($file['tmp_name']) : @imagecreatefromjpeg($file['tmp_name']);
        Accounts::check($image, $message);
        if ($png) {
            imagesavealpha($image, true);
        }
        ob_start();
        try {
            $ok = $png ? imagepng($image) : imagejpeg($image, null, 90);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        Accounts::check($ok && $bytes && strlen($bytes) <= 2097152,
            'Die neu kodierte Grafik überschreitet 2 MiB. Bitte eine kleinere Grafik auswählen.');
        return [$png ? 'image/png' : 'image/jpeg', $bytes];
    }
}
