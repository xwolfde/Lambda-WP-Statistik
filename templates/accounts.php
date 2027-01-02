<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($a) || !$a instanceof Accounts) {
    exit;
}

function escapeAccount(string|int $text): string {
    return \Xwolf\Lambda\HttpGuard::html($text);
}

function form(string $action, array $hidden = [], bool $upload = false): void {
    echo $upload ? '<form method="post" enctype="multipart/form-data">' : '<form method="post">';
    foreach (['action' => $action, 'csrf' => $_SESSION['csrf']] + $hidden as $key => $value) {
        echo '<input type="hidden" name="' . escapeAccount($key) . '" value="' . escapeAccount($value) . '">';
    }
}

function submit(string $label): void {
    echo '<button type="submit">' . escapeAccount($label) . '</button></form>';
}

function field(string $name, string $label, string $type = 'text', string $value = '', bool $required = true): void {
    $limits = $name === 'password' && $label !== 'Passwort' ? ' minlength="12" maxlength="128" autocomplete="new-password"' : '';
    echo '<label>' . escapeAccount($label) . '<input name="' . escapeAccount($name) . '" type="' . $type . '" value="' .
        escapeAccount($value) . '"' . $limits . ($required ? ' required' : '') . '></label>';
}

/** Offer only identifiers accepted by the profile and installation validators. */
function timezoneSelect(string $id, string $selected): void {
    $zones = timezone_identifiers_list();
    echo '<select name="timezone" id="' . escapeAccount($id) . '" required>';
    if (!in_array($selected, $zones, true)) {
        echo '<option value="" selected disabled>Zeitzone auswählen</option>';
    }
    $group = null;
    foreach ($zones as $zone) {
        $parts = explode('/', $zone, 2);
        if ($group !== $parts[0]) {
            if ($group !== null) {
                echo '</optgroup>';
            }
            $group = $parts[0];
            echo '<optgroup label="' . escapeAccount($group) . '">';
        }
        echo '<option value="' . escapeAccount($zone) . '"' . ($zone === $selected ? ' selected' : '') . '>'
            . escapeAccount(str_replace('_', ' ', $parts[1] ?? $zone)) . '</option>';
    }
    echo '</optgroup></select>';
}

function credentials(): void {
    field('email', 'E-Mail', 'email');
    field('password', 'Neues Passwort (12–128 Zeichen)', 'password');
}

function resetForm(int $id, int $tenant): void {
    echo '<details><summary>Zugang zurücksetzen</summary>';
    form('reset', ['target' => $id, 'tenant' => $tenant]);
    field('password', 'Neues Passwort (12–128 Zeichen)', 'password');
    echo '<label><input type="checkbox" name="clear"> Auch TOTP und Ersatzcodes löschen</label>';
    submit('Passwort ersetzen und alle Sitzungen beenden');
    echo '</details>';
}
?>
<!doctype html>
<html lang="de" class="xls">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light dark">
    <script nonce="<?= XLS_SCRIPT_NONCE ?>"><?php readfile(\Xwolf\Lambda\Config::ROOT . '/build/js/theme.js'); ?></script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= SitePages::TITLES[$slug ?? ''] ?? match (true) {
        $imports => 'Datenimport',
        $plants => 'Anlagen', $editing => 'Einstellungen', $dashboard => 'Dashboard', $account => 'Konto', default => 'Zugang',
    } ?> · <?= escapeAccount($siteTitle) ?></title>
    <link rel="icon" type="image/png" href="<?= escapeAccount($logoUrl) ?>">
    <link rel="stylesheet" href="<?= escapeAccount($config->stylesheet) ?>">
    <script defer src="<?= escapeAccount($config->javascript) ?>"></script>
</head>
<body<?= $signedIn ? ' class="workspace"' : '' ?>>
<header class="masthead">
    <strong><img src="<?= escapeAccount($logoUrl) ?>" alt=""> <?= escapeAccount($siteTitle) ?></strong>
    <?php if ($signedIn) { ?>
        <nav aria-label="Hauptmenü">
            <a href="./"<?= $dashboard ? ' aria-current="page"' : '' ?>>Dashboard</a>
            <?php if (!$guest) { ?>
            <a href="./?page=installations"<?= $plants ? ' aria-current="page"' : '' ?>>Anlagen</a>
            <a href="./?page=account"<?= $account ? ' aria-current="page"' : '' ?>>Konto</a>
            <?php } ?>
            <?php if (!empty($user['system_admin'])) { ?>
                <a href="./?page=settings"<?= $editing ? ' aria-current="page"' : '' ?>>Einstellungen</a>
            <?php } ?>
        </nav>
    <?php } ?>
    <button type="button" id="theme" hidden>Dunkler Modus</button>
    <?php if ($signedIn) {
        form('logout');
        submit('Abmelden');
    } ?>
</header>
<main class="<?= match (true) {
    $imports => 'accounts installations imports',
    (bool) $slug => 'site-page', $dashboard => 'dashboard', $plants => 'accounts installations',
    $editing => 'accounts site-settings', $account => 'accounts my-account', default => 'accounts',
} ?>">
<?php
if (isset($_SESSION['deletion_notice'])) {
    echo '<p role="status">' . escapeAccount($_SESSION['deletion_notice']) . '</p>';
    unset($_SESSION['deletion_notice']);
}
if ($error) {
    echo '<p role="alert" class="missing">' . escapeAccount($error) . '</p>';
}
if ($slug) {
    require __DIR__ . '/page.php';
} elseif ($editing) {
    require __DIR__ . '/settings.php';
} elseif ($plants) {
    require __DIR__ . '/installations.php';
} elseif ($this->codes) {
    echo '<h1>Ersatzcodes sichern</h1><p>Diese Codes erscheinen nur einmal. Bewahre sie getrennt vom Passwort auf. Jeder Code gilt einmal.</p><pre>';
    echo implode("\n", $this->codes);
    echo '</pre><a href="./">Weiter zum Dashboard</a>';
} elseif ($pending) {
    $setup = $pending['mode'] === 'install';
    $issuer = rawurlencode($config->title);
    $uri = 'otpauth://totp/' . $issuer . ':' . rawurlencode($pending['name']) . '?secret=' . $secret . '&issuer=' . $issuer . '&period=30&digits=6';
    echo '<h1>TOTP einrichten</h1><p>Scanne den QR-Code mit deiner Authenticator-App oder gib den Schlüssel manuell ein.</p>';
    echo '<canvas hidden data-otp="' . escapeAccount($uri) . '"></canvas><p><code>' . escapeAccount($secret) . '</code></p>';
    form($setup ? 'install' : 'activate');
    if ($setup) {
        echo '<p>Plattform-Admin und erster Anlagenbesitzer · ' . escapeAccount($pending['name']) . '</p>';
        field('install_token', 'Installationsschlüssel erneut eingeben', 'password');
        field('name', 'Erster Mandant');
        field('display_name', 'Name für das öffentliche Impressum (optional)', 'text', '', false);
        echo '<p>Name und E-Mail-Adresse werden einmalig ins öffentliche Impressum übernommen.</p>';
        credentials();
    }
    field('code', 'Sechsstelliger Code aus der App');
    submit('Einrichtung bestätigen');
    form('cancel');
    submit('Abbrechen');
} elseif (!$installed) {
    echo '<h1>Ersteinrichtung</h1>';
    if (strlen($config->installToken) >= 32) {
        form('setup');
        field('install_token', 'Installationsschlüssel', 'password');
        field('username', 'Benutzername (A–Z, a–z, 0–9, Punkt, Bindestrich, Unterstrich)');
        submit('Weiter zu TOTP');
    } else {
        echo '<p>INSTALL_TOKEN fehlt. Anleitung in docs/SECURITY.md.</p>';
    }
} elseif (!$user && !$guest && (isset($_GET['guest']) || ($_POST['action'] ?? '') === 'guest_login')) {
    $invitation = $_POST['invitation'] ?? $_GET['guest'] ?? '';
    echo '<h1>Gastanmeldung</h1>';
    form('guest_login', ['invitation'=>is_string($invitation) ? $invitation : '']);
    field('email', 'E-Mail', 'email');
    field('password', 'Passwort', 'password');
    submit('Anmelden');
} elseif (!$user && !$guest) {
    echo '<h1>Anmelden</h1>';
    form('login');
    field('username', 'Benutzername');
    field('password', 'Passwort', 'password');
    if (!$this->sessions->trusted) {
        field('code', 'TOTP oder Ersatzcode (beim ersten Mal leer lassen)', 'text', '', false);
    }
    echo '<label><input type="checkbox" name="remember"> Auf diesem Gerät 30 Tage angemeldet bleiben</label>';
    submit('Anmelden');
} elseif ($dashboard) {
    require __DIR__ . '/dashboard.php';
} else {
    require __DIR__ . '/profile.php';
}
?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
