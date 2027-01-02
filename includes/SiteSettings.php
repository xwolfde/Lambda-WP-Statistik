<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Global branding and dashboard preferences. */
final class SiteSettings {
    public const DEFAULT_SCOP_MAX = 8;
    public const LOGO = 'assets/logo.png';

    public function __construct(private Accounts $accounts) {
    }

    public function read(): array {
        try {
            $row = $this->accounts->query('SELECT title, logo IS NOT NULL AS custom_logo, revision, season_days, default_period, scop_max
                FROM site_settings WHERE id=1')->fetch();
        } catch (\PDOException $error) {
            $code = $error->errorInfo[1] ?? 0;
            if ($code === 1054) {
                // Older installation before the first administrator visit.
                $columns = $this->accounts->query('SHOW COLUMNS FROM site_settings')->fetchAll(\PDO::FETCH_COLUMN);
                $row = $this->accounts->query('SELECT title, logo IS NOT NULL AS custom_logo, revision'
                    . (in_array('season_days', $columns, true) ? ', season_days' : '')
                    . (in_array('default_period', $columns, true) ? ', default_period' : '')
                    . ' FROM site_settings WHERE id=1')->fetch();
            } elseif ($code === 1146) {
                $row = false;
            } else {
                throw $error;
            }
        }
        if (!isset(Dashboard::presets()[$row['default_period'] ?? ''])) {
            $row = ['default_period'=>Dashboard::DEFAULT_PERIOD] + ($row ?: []);
        }
        return $row + ['scop_max'=>self::DEFAULT_SCOP_MAX, 'title'=>null, 'custom_logo'=>false, 'revision'=>0, 'season_days'=>HeatingSeasons::DEFAULT_DAYS];
    }

    public function serveLogo(): void {
        $logo = $this->read()['custom_logo']
            ? $this->accounts->query('SELECT logo FROM site_settings WHERE id=1')->fetchColumn() : null;
        header('Content-Type: image/png');
        header('Cache-Control: no-cache');
        if ($logo) {
            echo $logo;
        } else {
            readfile(Config::ROOT . '/' . self::LOGO);
        }
    }

    public function save(array $user, array $fields, ?array $file): void {
        Accounts::check($user['system_admin']);
        Accounts::check(ctype_digit($fields['revision']));
        $this->accounts->query('INSERT INTO site_settings(id,scop_max) VALUES(1,?) ON DUPLICATE KEY UPDATE id=id', self::DEFAULT_SCOP_MAX);
        if ($fields['action'] === 'save_website') {
            $result = $this->saveWebsite($fields, $file);
        } else {
            $result = $this->saveGeneral($fields);
        }
        Accounts::check($result->rowCount(), 'Die Einstellungen wurden zwischenzeitlich geändert. Bitte erneut prüfen.');
        $this->accounts->event('site_settings', $user['id']);
    }

    private function saveGeneral(array $fields): \PDOStatement {
        $current = $this->read();
        $period = $fields['default_period'] ?? $current['default_period'];
        Accounts::check(is_string($period) && isset(Dashboard::presets()[$period]), 'Bitte einen gültigen Standardzeitraum auswählen.');
        $maximum = $fields['scop_max'] ?? (string) $current['scop_max'];
        Accounts::check(ctype_digit($maximum) && (int) $maximum >= 1 && (int) $maximum <= 100,
            'Bitte für die Arbeitszahl-Skala eine ganze Zahl zwischen 1 und 100 eingeben.');
        $days = $fields['season_days'] ?? (string) $current['season_days'];
        Accounts::check(ctype_digit($days) && (int) $days >= 1 && (int) $days <= HeatingSeasons::MAX_DAYS,
            'Bitte für die Heizperiode eine ganze Zahl zwischen 1 und ' . HeatingSeasons::MAX_DAYS . ' eingeben.');
        return $this->accounts->query('UPDATE site_settings SET season_days=?, default_period=?, scop_max=?,
            revision=revision+1 WHERE id=1 AND revision=?', (int) $days, $period, (int) $maximum, $fields['revision']);
    }

    private function saveWebsite(array $fields, ?array $file): \PDOStatement {
        $title = trim($fields['title']);
        Accounts::check(mb_check_encoding($title) && mb_strlen($title) <= 120 && !preg_match('/[[:cntrl:]]/', $title),
            'Der Titel darf höchstens 120 Zeichen und keine Steuerzeichen enthalten.');
        $action = $fields['logo_action'] ?? 'keep';
        Accounts::check(in_array($action, ['keep','reset'], true));
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            Accounts::check($action !== 'reset', 'Bitte entweder ein Logo auswählen oder das Standardlogo wiederherstellen.');
            $action = 'upload';
        }
        $logo = $action === 'upload' ? $this->png($file) : null;
        return $this->accounts->query("UPDATE site_settings SET title=?, logo=IF(?='keep',logo,?),
            revision=revision+1 WHERE id=1 AND revision=?",
            $title === '' ? null : $title, $action, $logo, $fields['revision']);
    }

    private function png(?array $file): string {
        $message = 'Bitte eine PNG-Datei mit maximal 512 KiB und 1024 × 1024 Pixeln auswählen.';
        Accounts::check(extension_loaded('gd'), 'Für den PNG-Upload wird PHP-GD benötigt.');
        Accounts::check(HttpGuard::upload($file, 524288), $message);
        $size = @getimagesize($file['tmp_name']);
        Accounts::check($size && $size[2] === IMAGETYPE_PNG && max($size[0], $size[1]) <= 1024, $message);
        $image = @imagecreatefrompng($file['tmp_name']);
        Accounts::check($image, $message);
        imagesavealpha($image, true);
        ob_start();
        try {
            $written = imagepng($image);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        Accounts::check($written && $bytes && strlen($bytes) <= 1048576, 'Bitte ein kleineres PNG wählen.');
        return $bytes;
    }
}
