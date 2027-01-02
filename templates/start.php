<?php

declare(strict_types=1);

use Xwolf\Lambda\Config;
use Xwolf\Lambda\SitePages;

if (!isset($config) || !$config instanceof Config) {
    http_response_code(404);
    exit;
}
$slug = SitePages::requested();
?>
<!doctype html>
<html lang="<?= $this->escape(Config::LANGUAGE) ?>" class="xls">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light dark">
    <script nonce="<?= XLS_SCRIPT_NONCE ?>"><?php readfile(\Xwolf\Lambda\Config::ROOT . '/build/js/theme.js'); ?></script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->escape($config->title) ?> · <?= SitePages::TITLES[$slug ?? ''] ?? 'Systemcheck' ?></title>
    <link rel="icon" type="image/png" href="<?= \Xwolf\Lambda\SiteSettings::LOGO ?>">
    <link rel="stylesheet" href="<?= $this->escape($config->stylesheet) ?>">
    <script defer src="<?= $this->escape($config->javascript) ?>"></script>
</head>
<body>
    <header class="masthead">
        <strong><img src="<?= \Xwolf\Lambda\SiteSettings::LOGO ?>" alt=""> <?= $this->escape($config->title) ?></strong>
        <button type="button" id="theme" hidden>Dunkler Modus</button>
    </header>
    <main class="<?= $slug ? 'site-page' : 'system-check' ?>">
        <?php if ($slug) {
            require __DIR__ . '/page.php';
        } else { ?>
        <p class="eyebrow">Systemcheck</p>
        <h1>Die Startseite läuft.</h1>
        <p>Hier siehst du, welche Voraussetzungen für den Import von Trendlogs erfüllt sind.</p>
        <ul class="checks">
            <?php foreach ($checks as $name => $available) { ?>
                <li>
                    <span><?= $this->escape($name) ?></span>
                    <strong class="<?= $available ? 'ready' : 'missing' ?>">
                        <?= $available ? 'Verfügbar' : 'Fehlt' ?>
                    </strong>
                </li>
            <?php } ?>
        </ul>
        <?php if ($databaseConnected) { ?>
            <p>Für die Anmeldung PHP-Erweiterungen, Argon2id, Composer und AUTH_KEY prüfen. Anleitung in docs/SECURITY.md.</p>
            <p>MySQL ist verbunden. Die Mindestversion <?= $this->escape($config->minimumMysql) ?> ist erfüllt.</p>
        <?php } else { ?>
            <p>Die Verbindung zu MySQL ab <?= $this->escape($config->minimumMysql) ?> ist noch nicht eingerichtet.</p>
        <?php } ?>
        <?php } ?>
    </main>
    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
