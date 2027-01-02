<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($user['id'], $a)) {
    exit;
}
$id = $user['id'];
?>
<p class="eyebrow">Mein Konto</p>
<h1><?= escapeAccount($user['display_name'] ?: $user['username']) ?></h1>
<nav class="subtabs" aria-label="Bereiche meines Kontos">
    <?php foreach ($accountTabs as $key => $label) { ?>
        <a href="./?page=account&amp;tab=<?= $key ?>"<?= $accountTab === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
    <?php } ?>
</nav>
<?php
if ($accountTab === 'profile') {
    form('profile');
    echo '<label>Loginname<input type="text" value="' . escapeAccount($user['username']) . '" readonly></label>';
    field('email', 'E-Mail', 'email', $user['email']);
    field('display_name', 'Name', 'text', $user['display_name'], false);
    echo '<div><label for="profile-timezone">Zeitzone</label>';
    timezoneSelect('profile-timezone', $profileTime->zone->getName());
    echo '</div>';
    submit('Profil speichern');
} elseif ($accountTab === 'password' || $accountTab === 'factor') {
    form($accountTab);
    field('current', 'Aktuelles Passwort', 'password');
    field('code', 'Frischer TOTP-Code oder Ersatzcode');
    if ($accountTab === 'password') {
        field('password', 'Neues Passwort (12–128 Zeichen)', 'password');
    }
    submit($accountTab === 'password' ? 'Passwort ändern' : 'TOTP und Ersatzcodes erneuern');
} elseif ($accountTab === 'sessions') {
    foreach ($a->query('SELECT s.id,s.started,s.touched,t.expires FROM user_sessions s LEFT JOIN user_tokens t ON t.session_id=s.id
        WHERE user_id=? AND (t.expires>NOW() OR (s.touched>NOW()-INTERVAL 1 HOUR AND s.started>NOW()-INTERVAL 12 HOUR))', $id) as $session) {
        form('revoke', ['sid' => $session['id']]);
        echo 'Seit ' . $profileTime->database($session['started']) . ' · zuletzt ' . $profileTime->database($session['touched']);
        if ($session['expires']) {
            echo ' · gespeichert bis ' . $profileTime->database($session['expires']);
        }
        submit($session['id'] === $user['sid'] ? 'Diese Sitzung beenden' : 'Sitzung beenden');
    }
    form('all');
    submit('Überall abmelden');
} elseif ($accountTab === 'deletion') {
    require __DIR__ . '/account-deletion.php';
} elseif ($accountTab === 'views') {
    require __DIR__ . '/settings-views.php';
} elseif ($accountTab === 'guests') {
    require __DIR__ . '/guests.php';
}
