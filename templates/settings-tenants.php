<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($user['system_admin'])) {
    exit;
}
echo '<h2>Mandanten</h2>';
if (isset($_SESSION['tenant_deleted'])) {
    echo '<p role="status">' . escapeAccount($_SESSION['tenant_deleted']) . '</p>';
    unset($_SESSION['tenant_deleted']);
}
echo '<details><summary>Anlagenbesitzer anlegen</summary>';
form('create_owner');
field('name', 'Name des eigenen Bereichs');
field('username', 'Benutzername');
credentials();
echo '<p>Das Konto erhält einen eigenen Bereich für Anlagen, Messdaten, Ansichten und Gäste.</p>';
submit('Anlagenbesitzer anlegen');
echo '</details>';
echo '<details><summary>Neuer Bereich für ein bestehendes Konto</summary>';
form('tenant');
field('name', 'Name des Bereichs');
echo '<label>Anlagenbesitzer<select name="target" required>';
foreach ($a->query("SELECT id,username FROM users u WHERE enabled AND (id=? OR NOT EXISTS
    (SELECT 1 FROM tenant_memberships m WHERE m.user_id=u.id AND active AND role_key='admin')) ORDER BY username", $user['id']) as $entry) {
    echo '<option value="' . $entry['id'] . '">' . escapeAccount($entry['username']) . '</option>';
}
echo '</select></label>';
submit('Bereich anlegen');
echo '</details>';
foreach ($a->query('SELECT id,name FROM tenants ORDER BY name,id') as $tenant) {
    $tid = $tenant['id'];
    $retry = ($_POST['action'] ?? '') === 'delete_tenant' && (int) ($_POST['tenant'] ?? 0) === $tid;
    echo '<details' . ($retry ? ' open' : '') . '><summary>' . escapeAccount($tenant['name']) . ' · ID ' . $tid . '</summary>';
    foreach ($a->query('SELECT m.user_id,m.role_key,u.username,u.enabled FROM tenant_memberships m
        JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.active ORDER BY u.username', $tid) as $member) {
        $owner = $member['role_key'] === 'admin';
        $role = $owner ? 'Anlagenbesitzer' : ($member['role_key'] === 'editor' ? 'Altzugang mit Bearbeitungsrechten' : 'Alter Lesezugang');
        echo '<p><strong>' . escapeAccount($member['username']) . '</strong> · ' . $role . ($member['enabled'] ? '' : ' · Gesperrt') . '</p>';
        if (!$owner) {
            form('remove_legacy', ['tenant'=>$tid,'target'=>$member['user_id']]);
            echo '<label><input type="checkbox" name="confirm" value="yes" required> Zugriff auf diesen Bereich entfernen</label>';
            submit('Altzugang entfernen');
        }
    }
    echo '<details' . ($retry ? ' open' : '') . '><summary>Mandant löschen</summary>';
    form('delete_tenant', ['tenant'=>$tid]);
    echo '<p>Du löschst <strong>' . escapeAccount($tenant['name']) . ' (ID ' . $tid . ')</strong> mit allen Anlagen, '
        . 'Messdaten, Importarchiven, Ansichten, Freigaben und Mitgliedschaften endgültig. '
        . 'Benutzerkonten und andere Mandanten bleiben erhalten.</p>';
    field('confirm_name', 'Gib zur Bestätigung den Mandantennamen ein');
    echo '<label><input type="checkbox" name="confirm" value="yes" required> Ich bestätige die endgültige Löschung.</label>';
    submit('Mandant endgültig löschen');
    echo '</details></details>';
}
