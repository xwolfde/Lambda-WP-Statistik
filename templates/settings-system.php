<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($user['system_admin'])) {
    exit;
}
$id = $user['id'];
echo '<h2>Systemverwaltung</h2>';
echo '<details' . (isset($_GET['storage']) ? ' open' : '') . '><summary>Speicherbelegung</summary>';
echo '<p><a href="./?page=settings&amp;tab=system&amp;storage=1">Speicherbelegung prüfen</a></p>';
if (isset($_GET['storage'])) {
    $usage = (new StorageUsage($a, $config))->read($user);
    echo '<p>Datenbank mit Indizes (Schätzung) · ' . number_format($usage['database'] / 1000000, 2, ',', '.') . ' MB von 500 MB</p>';
    echo '<p>Trendlog-Archiv · ' . number_format($usage['archive'] / 1000000, 2, ',', '.') . ' MB · '
         . 'Erfasste Dateien · ' . $usage['files'] . '</p>';
    echo '<p>Das Archiv ist Teil des Webspeichers von 50 GB. Die Gesamtbelegung einschließlich weiterer Dateien beim Hoster prüfen.</p>';
    if ($usage['missing']) {
        echo '<p role="alert">Unvollständige Messung. Nicht prüfbare Archiveinträge · ' . $usage['missing'] . '</p>';
    }
    if ($usage['database'] >= Config::DATABASE_BUDGET || $usage['archive'] >= Config::WEB_BUDGET) {
        echo '<p role="alert">Speichergrenze erreicht. Bitte die Belegung vor weiteren Importen prüfen.</p>';
    }
}
echo '</details>';
foreach ($a->query('SELECT id,username,email,system_admin,enabled,last_login_utc FROM users ORDER BY username') as $account) {
    $target = $account['id'];
    echo '<details><summary>' . escapeAccount($account['username']) . ($target === $id ? ' · Plattform-Admin' : '')
        . ($account['enabled'] ? '' : ' · Gesperrt') . '</summary><p>' . escapeAccount($account['email'])
        . ' · Letzte Anmeldung ' . $profileTime->database($account['last_login_utc']) . '</p>';
    if ($target !== $id) {
        form('enabled', ['target' => $target]);
        submit($account['enabled'] ? 'Konto sperren' : 'Konto aktivieren');
        resetForm($target, 0);
    }
    echo '</details>';
}
