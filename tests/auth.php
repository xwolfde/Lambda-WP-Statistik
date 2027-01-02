<?php

declare(strict_types=1);

use PragmaRX\Google2FA\Google2FA;
use Xwolf\Lambda\Factors;

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    exit(1);
}
require dirname(__DIR__) . '/includes/autoload.php';
require dirname(__DIR__) . '/vendor/autoload.php';

function verifyAuth(bool $condition, string $test): void {
    if (!$condition) {
        throw new RuntimeException($test);
    }
    echo "OK $test\n";
}

function requestAuth(array $fields = [], string $page = '', int $expectedStatus = 200): string {
    global $cookies, $base, $csrf;
    $curl = curl_init($base . $page);
    $lines = [];
    foreach ($cookies as $name => $value) {
        $lines[] = "$name=$value";
    }
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 8, CURLOPT_PROXY => '']);
    if ($lines) {
        curl_setopt($curl, CURLOPT_COOKIE, implode('; ', $lines));
    }
    if ($fields) {
        $fields += ['csrf' => $csrf];
        curl_setopt($curl, CURLOPT_POSTFIELDS, isset($fields['installation_file']) || isset($fields['diagram']) || isset($fields['logo']) || isset($fields['logs']) || isset($fields['oszi']) ? $fields : http_build_query($fields));
    }
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($status !== $expectedStatus && !($status === 303 && $expectedStatus === 200)) {
        throw new RuntimeException('HTTP ' . $status . ' ' . ($fields['action'] ?? 'GET')
            . ' /' . explode('?', $page, 2)[0] . ' (erwartet ' . $expectedStatus . ')');
    }
    preg_match_all('/^Set-Cookie: ([^=]+)=([^;]*)/mi', $response, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        if ($match[2] === 'deleted') {
            unset($cookies[$match[1]]);
        } else {
            $cookies[$match[1]] = $match[2];
        }
    }
    if ($status === 303) {
        preg_match('/^Location: \.\/(\?page=[a-z]+(?:&tab=[a-z]+)?(?:&destination=\d+%3A\d+)?)?(?:#plant-\d+-\d+)?\r?$/mi', $response, $redirect);
        return requestAuth([], $redirect[1] ?? '');
    }
    if (preg_match('/name="csrf" value="(\w+)"/', $response, $m)) {
        $csrf = $m[1];
    }
    return $response;
}

function secretAuth(string $page): string {
    if (!preg_match('/<code>([A-Z2-7]+)<\/code>/', $page, $m)) {
        throw new RuntimeException('TOTP-Einrichtung fehlt');
    }
    return $m[1];
}

verifyAuth(Factors::trusted('2001:db8:0:1::1', '2001:db8::/63')
    && !Factors::trusted('2001:db8:0:2::1', '2001:db8::/63')
    && Factors::trusted('192.168.10.31', '192.168.10.0/27')
    && !Factors::trusted('192.168.10.32', '192.168.10.0/27')
    && !Factors::trusted('127.0.0.1', ''), 'CIDR');
$client = parse_ini_file($argv[1], true, INI_SCANNER_RAW)['client'];
$port = (int) $client['port'];
$pdo = new PDO("mysql:host=127.0.0.1;port=$port", $client['user'], $client['password']);
// Match the application's UTC connection when setting up time-sensitive fixtures.
$pdo->exec("SET SESSION time_zone = '+00:00'");
$db = 'auth_test_' . bin2hex(random_bytes(6));
$dir = dirname(__DIR__) . '/private/' . $db;
$archive = dirname(__DIR__, 2) . '/' . $db . '_archive';
$server = null;
$apache = in_array('--apache', $argv, true);
$cookies = [];
$trusted = in_array('--trusted', $argv, true);
$base = 'http://127.0.0.1:18469/';
$pdo->exec("CREATE DATABASE $db");
try {
    if ($trusted) {
        $pdo->exec("USE $db");
        $pdo->exec("CREATE TABLE tenants(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL);
            CREATE TABLE users(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,username VARCHAR(120) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,totp_ciphertext VARBINARY(512),enabled BOOLEAN NOT NULL DEFAULT FALSE);
            CREATE TABLE tenant_memberships(tenant_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,
                role_key VARCHAR(32) NOT NULL,PRIMARY KEY(tenant_id,user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id),
                FOREIGN KEY(user_id) REFERENCES users(id));
            ");
        $schema = file_get_contents(dirname(__DIR__) . '/docs/schema.sql');
        $pdo->exec(substr($schema, strpos($schema, 'CREATE TABLE installations (')));
    }
    mkdir($dir, 0700, true);
    $token = bin2hex(random_bytes(32));
    $env = ['DB_HOST'=>'127.0.0.1','DB_PORT'=>(string) $port,'DB_DATABASE'=>$db,
        'IMPORT_ARCHIVE_DIR'=>$archive,'AUTH_AUDIT_DAYS'=>'37',
        'DB_USERNAME'=>$client['user'],'DB_PASSWORD'=>$client['password'],
        'LAMBDA_ENV_FILE'=>__DIR__ . '/bootstrap.env','INSTALL_TOKEN'=>$token,
        'AUTH_KEY'=>base64_encode(random_bytes(32)),'AUTH_TRUSTED_NETWORKS'=>$trusted ? '127.0.0.1/32' : ''];
    if ($apache) {
        // Use the local Apache modules, without the normal vhosts or their database settings.
        $home = dirname(realpath($argv[1]), 2);
        $root = str_replace('\\', '/', dirname(__DIR__));
        $parent = str_replace('\\', '/', dirname($home)) . '/';
        if (str_starts_with($root, $parent)) {
            $root = '../' . substr($root, strlen($parent));
        }
        $tmp = str_replace('\\', '/', $dir);
        $httpd = $home . '/Apache24/bin/httpd.exe';
        $conf = file_get_contents($home . '/conf/httpd.conf');
        verifyAuth(is_file($httpd) && str_contains($conf, 'Include "sites/*.conf"'), 'Local-server-Konfiguration');
        $conf = preg_replace('/^(?:Include |CustomLog |PidFile |ErrorLog ).*$/m', '', $conf);
        $conf .= <<<APACHE

Listen 127.0.0.1:18469
PidFile "run/$db.pid"
ErrorLog "logs/$db.log"
<VirtualHost 127.0.0.1:18469>
    ServerName 127.0.0.1
    ServerAlias localhost
    DocumentRoot "$root"
    <Directory "$root">
        Require local
        Options FollowSymLinks
        AllowOverride FileInfo Indexes Options
        php_admin_value session.save_path "$tmp"
        php_admin_value upload_tmp_dir "$tmp"
    </Directory>
</VirtualHost>

APACHE;
        $configFile = "$home/conf/$db.conf";
        $errorLog = "$home/logs/$db.log";
        $pidFile = "$home/run/$db.pid";
        verifyAuth(file_put_contents($configFile, $conf) !== false, 'Temporäre Apache-Konfiguration');
        // Apache must resolve the relative DocumentRoot against ServerRoot. Do not pass -T.
        $server = proc_open([$httpd, '-X', '-d', '.', '-f', "conf/$db.conf"], [], $pipes, $home, $env + getenv());
        sleep(2);
    } else {
        $server = proc_open([PHP_BINARY,'-d','session.save_path=' . $dir,'-d','upload_tmp_dir=' . $dir,'-d','error_log=php://stderr',
            '-S','127.0.0.1:18469','scripts/router.php'], [], $pipes, dirname(__DIR__), $env + getenv());
        usleep(650000);
    }
    verifyAuth(proc_get_status($server)['running'], 'Testserver');
    if ($apache) {
        verifyAuth(str_contains(requestAuth([], 'build/css/app.css'), '.xls'), 'Direkter Apache-Zugriff');
        requestAuth([], '.env', 403);
        requestAuth([], 'package.json', 403);
        requestAuth([], 'includes/Config.php', 403);
        verifyAuth(str_contains(requestAuth([], 'assets/logo.png'), 'image/png'), 'Apache liefert das Logo');
    }
    $setup = requestAuth();
    verifyAuth(str_contains($setup, 'Ersteinrichtung'), 'Leere Datenbank');
    verifyAuth(str_contains($setup, "form-action 'self'") && str_contains($setup, "frame-ancestors 'none'")
        && stripos($setup, 'X-Content-Type-Options: nosniff') !== false
        && stripos($setup, 'Cache-Control: no-store') !== false, 'Schutzheader');
    verifyAuth(preg_match('/^Set-Cookie: lambda_sid=.*HttpOnly.*SameSite=Lax/im', $setup) === 1,
        'Sitzungscookie mit HttpOnly und SameSite');
    requestAuth([], '?page[]=account', 400);
    requestAuth(['action'=>'setup','username'=>['test']], '', 400);
    verifyAuth(str_contains(requestAuth(), 'Ersteinrichtung'), 'Fehlerhafte Feldstruktur ohne Zustandsänderung');
    verifyAuth(str_contains(requestAuth(['action'=>'setup','csrf'=>'invalid']), 'abgelaufen'), 'CSRF');
    $root = ['username'=>'test.admin','install_token'=>$token];
    $secret = secretAuth(requestAuth(['action'=>'setup'] + $root));
    $otp = new Google2FA();
    $code = $otp->getCurrentOtp($secret);
    $password = bin2hex(random_bytes(10));
    if (!$trusted) {
        requestAuth(['action'=>'install','email'=>'admin@example.org','name'=>'Eins','password'=>$password,'code'=>'invalid'] + $root);
        verifyAuth($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")->fetchColumn() === 12,
            'Vor TOTP-Bestätigung nur Kontenschema');
        // The rolled-back enrollment consumed both IDs expected by the fixture.
        $pdo->exec("ALTER TABLE $db.users AUTO_INCREMENT=1");
        $pdo->exec("ALTER TABLE $db.tenants AUTO_INCREMENT=1");
    }
    $page = requestAuth(['action'=>'install','email'=>'admin@example.org','display_name'=>'Test Person','name'=>'Eins','password'=>$password,'code'=>$code] + $root);
    preg_match_all('/^[0-9a-f]{24}$/m', str_replace('<pre>', "\n", str_replace('</pre>', "\n", $page)), $codes);
    verifyAuth(count($codes[0]) === 10, 'Installation und Ersatzcodes');
    verifyAuth($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")->fetchColumn() === 31, '30 Tabellen und Ansicht');
    verifyAuth($pdo->query("SELECT COUNT(*) FROM $db.site_pages")->fetchColumn() === 3, 'Drei Seiten bei Erstinstallation');
    $nameColumns = "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema='$db' AND table_name='users'
        AND column_name IN ('first_name','last_name')";
    verifyAuth($pdo->query($nameColumns)->fetchColumn() === 0, 'Neuinstallation ohne alte Namensfelder');
    $pdo->exec("ALTER TABLE $db.users ADD first_name VARCHAR(120) NOT NULL DEFAULT '', ADD last_name VARCHAR(120) NOT NULL DEFAULT ''");
    $pdo->exec("UPDATE $db.users SET first_name='Alt', last_name='Datensatz' WHERE id=1");
    if ($trusted) {
        $pdo->exec("DROP TABLE $db.site_pages");
        $pdo->exec("DROP TABLE $db.site_settings");
        $pdo->exec("DROP TABLE $db.installation_revisions");
    } else {
        $pdo->exec("ALTER TABLE $db.site_settings DROP COLUMN season_days, DROP COLUMN default_period, DROP COLUMN scop_max");
    }
    $home = requestAuth();
    verifyAuth($pdo->query($nameColumns)->fetchColumn() === 0
        && $pdo->query("SELECT display_name FROM $db.users WHERE id=1")->fetchColumn() === 'Test Person',
        'Alte Namensfelder entfernt und bestehender Name unverändert');
    verifyAuth($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'
        AND table_name='installation_revisions'")->fetchColumn() === 1, 'Anlagenhistorie nach Schemaabgleich');
    verifyAuth(str_contains($home, '<h1>Dashboard</h1>') && str_contains($home, 'Noch keine Wärmepumpendaten')
        && substr_count($home, 'class="widget"') === 1 && !str_contains($home, 'admin@example.org')
        && !str_contains($home, 'Systemverwaltung'), 'Leeres Dashboard ohne Kontodaten');
    $accountPage = requestAuth([], '?page=account');
    verifyAuth(str_contains($accountPage, 'Loginname<input type="text" value="test.admin" readonly')
        && str_contains($accountPage, '>Name<input name="display_name"')
        && !str_contains($accountPage, 'first_name') && !str_contains($accountPage, 'last_name')
        && !str_contains($accountPage, 'Anzeigename'), 'Kompaktes Profil mit Loginname, E-Mail und Name');
    verifyAuth(substr_count($accountPage, 'href="./?page=account&amp;tab=') === 5
        && str_contains($accountPage, 'tab=profile" aria-current="page"')
        && str_contains($accountPage, 'Profil speichern') && !str_contains($accountPage, 'Überall abmelden')
        && str_contains(requestAuth([], '?page=account&tab=unknown'), 'Profil speichern'), 'Kontotabs mit Profil als Vorgabe');
    foreach (['password'=>'Passwort ändern','factor'=>'TOTP und Ersatzcodes erneuern',
        'sessions'=>'Diese Sitzung beenden','guests'=>'Gastzugänge'] as $name => $text) {
        $section = requestAuth([], '?page=account&tab=' . $name);
        verifyAuth(str_contains($section, 'tab=' . $name . '" aria-current="page"')
            && str_contains($section, $text) && !str_contains($section, 'Profil speichern'), 'Kontobereich ' . $name);
    }
    verifyAuth(str_contains(requestAuth(['action'=>'revoke','sid'=>'0']), 'tab=sessions" aria-current="page"')
        && str_contains(requestAuth(['action'=>'revoke','sid'=>'invalid']), 'tab=sessions" aria-current="page"'),
        'Sitzungstab nach Aktion und Eingabefehler');
    verifyAuth(!str_contains($accountPage, 'Systemverwaltung') && !str_contains($accountPage, 'name="role"') && !str_contains($accountPage, 'name="content"'), 'Konto ohne Seiteneditor');
    $general = requestAuth([], '?page=settings');
    verifyAuth(!str_contains($general, 'name="logo"') && !str_contains($general, 'name="title"')
        && str_contains($general, '>Website</a>'), 'Website getrennt von Allgemein');
    $settingsPage = requestAuth([], '?page=settings&tab=pages');
    verifyAuth(str_contains($settingsPage, 'name="logo"') && str_contains($settingsPage, 'name="title"')
        && !str_contains($settingsPage, 'name="default_period"') && substr_count($settingsPage, 'name="content"') === 3 && str_contains($settingsPage, 'rel="icon"'), 'Drei Seiteneditoren unter Einstellungen');
    verifyAuth(str_contains($home, 'class="xls"') && str_contains($home, 'xwolf Lambda Statistik')
        && str_contains($home, 'assets/logo.png'), 'Standardtitel und Logo');
    $settings = ['action'=>'save_settings','revision'=>'0'];
    $website = ['action'=>'save_website','revision'=>'0','title'=>'Test & <Haus>'];
    verifyAuth(str_contains(requestAuth([], '?page=settings'), 'name="season_days"')
        && str_contains(requestAuth($settings + ['season_days'=>'0']), 'ganze Zahl')
        && str_contains(requestAuth($settings + ['season_days'=>'366']), 'ganze Zahl'),
        'Heizperioden-Einstellung und Wertebereich');
    verifyAuth(str_contains(requestAuth($website + ['logo'=>new CURLFile(__FILE__, 'image/png', 'test.png')]),
        'Bitte eine PNG-Datei'), 'Ungültiges Logo abgewiesen');
    verifyAuth(str_contains(requestAuth([], '?page=settings'), 'value="8" aria-describedby="scop-help"')
        && str_contains(requestAuth($settings + ['scop_max'=>'0']), 'Arbeitszahl-Skala eine ganze Zahl')
        && str_contains(requestAuth($settings + ['scop_max'=>'101']), 'Arbeitszahl-Skala eine ganze Zahl'), 'Arbeitszahl Standard und Eingabegrenzen');
    requestAuth($settings + ['season_days'=>'3','scop_max'=>'8']);
    $saved = requestAuth(['revision'=>'1'] + $website + ['logo'=>new CURLFile(dirname(__DIR__) . '/assets/logo.png', 'image/png')]);
    verifyAuth((int) $pdo->query("SELECT season_days FROM $db.site_settings")->fetchColumn() === 3,
        'Tageszahl nach Schemaabgleich gespeichert');
    verifyAuth(str_contains($saved, 'Test &amp; &lt;Haus&gt;') && str_contains($saved, 'asset=logo&amp;v=2')
        && str_contains($saved, 'Einstellungen wurden gespeichert'), 'Titel und PNG gespeichert');
    verifyAuth(str_contains(requestAuth([], '?asset=logo'), "\x89PNG\r\n\x1a\n"), 'PNG abrufbar');
    verifyAuth(str_contains(requestAuth(['action'=>'save_website','title'=>'Test & <Haus>','logo_action'=>'reset','revision'=>'2']),
        'src="assets/logo.png"'), 'Standardlogo wiederhergestellt');
    $settings['revision'] = '3';
    $settings['season_days'] = '5';
    requestAuth($settings);
    $imprint = requestAuth([], '?page=impressum');
    verifyAuth(str_contains($imprint, '?page=settings&amp;tab=pages#edit-impressum') && str_contains($imprint, 'Test Person') && str_contains($imprint, 'admin@example.org')
        && !str_contains($imprint, 'test.admin'), 'Impressum mit Admin-Kontakt');
    $edit = ['action'=>'save_page','slug'=>'datenschutz','content'=>'<script>Test</script>','revision'=>'1'];
    verifyAuth(str_contains(requestAuth($edit), '&lt;script&gt;Test&lt;/script&gt;'), 'Seitentext maskiert');
    $conflict = requestAuth($edit);
    verifyAuth(str_contains($conflict, 'zwischenzeitlich') && str_contains($conflict, 'id="edit-datenschutz" open'), 'Versionskonflikt im geöffneten Editor');
    verifyAuth(str_contains(requestAuth(['action'=>'install','email'=>'test@example.org','name'=>'X'] + $root), 'nicht möglich'), 'Installationssperre');
    verifyAuth(str_contains(requestAuth(['action'=>'profile','email'=>'new@example.org','display_name'=>'<Test>',
        'timezone'=>'Europe/Berlin']), '&lt;Test&gt;'), 'Profil und HTML-Escaping');
    $create = ['action'=>'create_owner','username'=>'viewer','name'=>'Privater Bereich','password'=>$password];
    verifyAuth(str_contains(requestAuth($create + ['email'=>'']), 'erforderlich'), 'Pflichtfeld E-Mail');
    $tenantPage = requestAuth($create + ['email'=>'test@example.org']);
    verifyAuth(str_contains($tenantPage, '<h2>Mandanten</h2>') && str_contains($tenantPage, '>viewer<')
        && !str_contains($tenantPage, 'name="role"')
        && $pdo->query("SELECT role_key FROM $db.tenant_memberships WHERE tenant_id=2 AND user_id=2")->fetchColumn() === 'admin'
        && !$pdo->query("SELECT 1 FROM $db.tenant_memberships WHERE tenant_id=2 AND user_id=1")->fetchColumn(),
        'Anlagenbesitzer erhält eigenen isolierten Bereich');
    verifyAuth(str_contains(requestAuth(['action'=>'system','target'=>2]), 'nicht mehr verfügbar')
        && str_contains(requestAuth(['action'=>'role','target'=>1,'tenant'=>1,'role'=>'viewer']), 'nicht mehr verfügbar'),
        'Keine weiteren Plattformrechte oder alten Rollen vergeben');
    // Keep a legacy read-only membership to exercise migration without promoting it.
    $pdo->exec("UPDATE $db.tenant_memberships SET active=0 WHERE user_id=2 AND tenant_id=2;
        INSERT INTO $db.tenant_memberships(tenant_id,user_id,role_key) VALUES(1,2,'viewer'),(2,1,'admin');
        UPDATE $db.tenants SET name='Zwei' WHERE id=2");
    $plant = ['action'=>'save_installation','tenant'=>1,'installation'=>0,'device'=>0,'revision'=>0,
        'name'=>'Haus <A>', 'timezone'=>'Europe/Berlin','label'=>'Gerät A','model'=>'Testmodell','firmware'=>'Test A'];
    verifyAuth(str_contains(requestAuth([], '?page=installations'), 'Noch keine Anlage'), 'Anlagenübersicht');
    verifyAuth(str_contains(requestAuth(array_replace($plant, ['timezone'=>'unbekannt'])), 'IANA'), 'Zeitzonenprüfung');
    verifyAuth(str_contains(requestAuth($plant + ['circuit_count'=>'zwei']), 'ganze Zahl')
        && str_contains(requestAuth($plant + ['buffer_present'=>'no','buffer_litres'=>'100']), 'vorhandenen Speicher')
        && str_contains(requestAuth($plant + ['dhw_present'=>'yes','dhw_litres'=>'0']), 'ganze Zahl'), 'Heizkreise und Speicher validieren');
    verifyAuth(str_contains(requestAuth($plant + ['watts_circuit_1'=>'-5']), 'positive Leistung'), 'Negative Leistung abgelehnt');
    $rates = ['day_price'=>'32,50','dual_rate'=>'yes','night_price'=>'21','night_from'=>'22:15','night_until'=>'06:30'];
    verifyAuth(str_contains(requestAuth($plant + ['day_price'=>'-1']), 'Strompreis')
        && str_contains(requestAuth($plant + ['night_until'=>'22:15'] + $rates), 'verschieden')
        && str_contains(requestAuth($plant + ['night_from'=>'25:00'] + $rates), 'Stunden und Minuten'),
        'Stromtarif validieren');
    verifyAuth(str_contains(requestAuth($plant + $rates + ['valid_from'=>'2023-02-29']), 'gültiges Tarifdatum')
        && str_contains(requestAuth($plant + $rates + ['day_price_1'=>'22']), 'Pro Startdatum'),
        'Ungültige und doppelte Tarifdaten ablehnen');
    $plant += $rates + ['valid_from'=>'2000-01-02','day_price_1'=>'42','valid_from_1'=>'2000-01-01'];
    $plant += ['circuit_count'=>'2','dhw_present'=>'yes','dhw_litres'=>'250','buffer_present'=>'no','watts_circuit_1'=>'35'];
    verifyAuth(str_contains(requestAuth($plant), 'Haus &lt;A&gt;'), 'Anlage angelegt und maskiert');
    $mine = requestAuth([], '?page=installations');
    verifyAuth(str_contains($mine, '<div class="plant-diagram">')
        && str_contains($mine, '<strong>Schemabild der Anlage</strong> · Haus &lt;A&gt;')
        && str_contains($mine, '<strong>2 Heizkreise</strong>')
        && str_contains($mine, '<strong>Warmwasserspeicher · 250 l</strong>')
        && str_contains($mine, 'Nicht vorhanden · Pufferspeicher'), 'Schemabild mit Heizkreisen und Warmwasserspeicher');
    $newPlant = requestAuth([], '?page=installations&tab=new');
    verifyAuth(str_contains($mine, '>Meine Anlagen</a>') && !str_contains($mine, '?page=imports')
        && str_contains($mine, 'tab=imports&amp;destination=1:1') && !str_contains($mine, 'Anlage anlegen')
        && str_contains($newPlant, 'Anlage anlegen') && !str_contains($newPlant, 'Angaben bearbeiten'), 'Anlagentabs und Importlink');
    foreach ([$mine, $newPlant, $accountPage] as $zonePage) {
        verifyAuth(str_contains($zonePage, '<select name="timezone"')
            && str_contains($zonePage, '<option value="Europe/Berlin" selected>')
            && !str_contains($zonePage, 'list="plant-zones"'), 'Zeitzone als Auswahl mit Vorgabe');
    }
    $other = array_replace($plant, ['tenant'=>2, 'name'=>'Fremdes Haus','circuit_count'=>'0','dhw_present'=>'','dhw_litres'=>'','buffer_present'=>'yes','buffers'=>'Puffer <B>']);
    verifyAuth(str_contains(requestAuth($other), 'Fremdes Haus'), 'Zweiter Mandant mit gleicher lokaler ID');
    $diagrams = requestAuth([], '?page=installations');
    verifyAuth(str_contains($diagrams, 'Unbekannt · Warmwasserspeicher')
        && str_contains($diagrams, 'Nicht vorhanden · Heizkreise')
        && str_contains($diagrams, '<strong>Pufferspeicher</strong>Puffer &lt;B&gt;'), 'Schemabild trennt fehlende Angaben und Nullwerte');
    $update = array_replace($plant, ['installation'=>1,'device'=>1,'revision'=>1,'firmware'=>'Test B']);
    $changes = requestAuth($update);
    verifyAuth(str_contains($changes, 'Test B') && !str_contains($changes, '<summary>Änderungshistorie')
        && str_contains(requestAuth([], '?page=installations&tab=history'), 'Test A'), 'Änderung mit Historie');
    verifyAuth(str_contains(requestAuth($update), 'inzwischen geändert'), 'Veraltete Version abgewiesen');
    $extra = array_replace($update, ['device'=>0,'revision'=>2,'label'=>'Gerät B']);
    verifyAuth(!str_contains($mine, 'Wärmepumpe hinzufügen')
        && str_contains(requestAuth($extra), 'eine neue Anlage anlegen')
        && !str_contains(requestAuth([], '?page=installations'), 'Gerät B'), 'Keine zweite Wärmepumpe pro Anlage');
    $added = requestAuth(array_replace($plant, ['name'=>'Haus B','label'=>'Gerät B']));
    verifyAuth(str_contains($added, 'Gerät B') && str_contains($added, 'name="circuit_count" value="2"')
        && str_contains($added, 'name="dhw_litres" value="250"') && str_contains($added, 'Messkonzept')
        && str_contains($added, 'Wärmepumpentyp') && str_contains($added, 'SW-Version')
        && str_contains($added, 'Konfiguration Module') && str_contains($added, 'E-Meter Messpunkt')
        && str_contains($added, 'popover'), 'Zweite Anlage mit Hilfen und Speicher');
    $otherUpdate = array_replace($other, ['installation'=>1,'device'=>2,'revision'=>1,'name'=>'Falsche Zuordnung']);
    verifyAuth(str_contains(requestAuth($otherUpdate), 'passen nicht') && !str_contains(requestAuth([], '?page=installations'), 'Falsche Zuordnung'),
        'Gerätebezug und Rollback');
    $diagram = ['action'=>'upload_diagram','tenant'=>2,'installation'=>1,'diagram_token'=>''];
    $badImage = new CURLFile(__FILE__, 'image/png', 'test.png');
    verifyAuth(str_contains(requestAuth($diagram + ['diagram'=>$badImage]), 'gültige PNG- oder JPEG'), 'Schemabild lehnt falsche PNG ab');
    $png = new CURLFile(dirname(__DIR__) . '/assets/logo.png', 'image/png');
    $custom = requestAuth($diagram + ['diagram'=>$png]);
    verifyAuth(preg_match('/diagram=([a-f0-9]{32})/', $custom, $match)
        && !str_contains($custom, '<strong>Pufferspeicher</strong>Puffer &lt;B&gt;')
        && str_contains($custom, '<strong>2 Heizkreise</strong>'), 'Schemabild nur für gewählte Anlage ersetzt');
    $picture = '?page=installations&diagram=';
    verifyAuth(str_contains(requestAuth([], $picture . $match[1]), "\x89PNG\r\n\x1a\n"), 'Schemabild als PNG');
    $jpg = tmpfile();
    try {
        imagejpeg(imagecreatetruecolor(20, 10), $jpg);
        $jpeg = new CURLFile(stream_get_meta_data($jpg)['uri'], 'image/jpeg', 'schema.jpg');
        $custom = requestAuth(['diagram_token'=>$match[1],'diagram'=>$jpeg] + $diagram);
        verifyAuth(preg_match('/diagram=([a-f0-9]{32})/', $custom, $second)
            && str_contains(requestAuth([], $picture . $second[1]), "\xff\xd8\xff"), 'Schemabild durch JPEG ersetzt');
    } finally {
        fclose($jpg);
    }
    requestAuth([], $picture . $match[1], 404);
    $resetImage = ['action'=>'reset_diagram','diagram_token'=>$second[1]] + $diagram;
    verifyAuth(str_contains(requestAuth(['diagram_token'=>$match[1]] + $resetImage), 'inzwischen geändert'), 'Veraltetes Schemabild geschützt');
    $pdo->exec("UPDATE $db.tenant_memberships SET active=0 WHERE user_id=1 AND tenant_id=2");
    verifyAuth(!str_contains(requestAuth([], '?page=installations'), 'Fremdes Haus'), 'Keine automatische Sicht für Systemadmin');
    requestAuth([], $picture . $second[1], 404);
    verifyAuth(str_contains(requestAuth($resetImage), 'Keine Berechtigung für dieses Schemabild'), 'Fremdes Schemabild geschützt');
    $pdo->exec("UPDATE $db.tenant_memberships SET active=1 WHERE user_id=1 AND tenant_id=2");
    verifyAuth(str_contains(requestAuth($resetImage), '<strong>Pufferspeicher</strong>Puffer &lt;B&gt;'), 'Automatisches Schemabild wiederhergestellt');
    requestAuth([], $picture . $second[1], 404);
    requestAuth(['action'=>'logout']);
    requestAuth([], '?page=settings&tab=system', 403);
    verifyAuth(str_contains(requestAuth(), 'Test &amp; &lt;Haus&gt;'), 'Seitentitel ohne Anmeldung');
    foreach (['impressum'=>'admin@example.org','datenschutz'=>'&lt;script&gt;Test','barrierefreiheit'=>'Barriere melden'] as $slug => $expected) {
        $public = requestAuth([], '?page=' . $slug);
        if ($slug === 'datenschutz') {
            verifyAuth(str_contains($public, '37 Tage') && str_contains($public, 'Gastzugänge und Downloads')
                && str_contains($public, 'IP-Zähler'), 'Datenschutz zeigt konfigurierte Frist und Gastzugänge nach Seitenbearbeitung');
            verifyAuth(str_contains($public, 'lambda_sid') && str_contains($public, 'lambda_keep')
                && str_contains($public, 'lambda-theme') && !str_contains($public, 'xls.layout.standard'),
                'Fester Speicherhinweis nach Seitenbearbeitung');
        } else {
            verifyAuth(!str_contains($public, 'id="browser-storage"') && !str_contains($public, 'id="data-retention"'), 'Speicherhinweis nur im Datenschutz');
        }
        verifyAuth(str_contains($public, $expected) && !str_contains($public, 'Seite bearbeiten'), 'Öffentlich ' . $slug);
    }
    $login = ['action'=>'login','username'=>'test.admin','password'=>$password,'remember'=>1];
    $ipKey = "UNHEX(SHA2('ip:127.0.0.1',256))";
    $pdo->exec("DROP TABLE $db.login_ip_failures");
    verifyAuth(str_contains(requestAuth(), 'Anmelden')
        && !$pdo->query("SELECT COUNT(*) FROM $db.login_ip_failures")->fetchColumn(), 'IP-Schema vor Anmeldung nachgerüstet');
    $bad = ['action'=>'login','username'=>'unknown','password'=>'wrong'];
    $pdo->exec("INSERT INTO $db.login_ip_failures(ip_hash,attempted) VALUES ($ipKey,NOW(6)-INTERVAL 1 HOUR)");
    for ($i = 1; $i <= 9; $i++) {
        $bad['username'] = 'unknown' . $i;
        verifyAuth(str_contains(requestAuth($bad), 'fehlgeschlagen'), 'IP-Fehlversuch ' . $i);
    }
    verifyAuth(str_contains(requestAuth([], '?page=impressum'), 'admin@example.org'), 'IP nach neun Versuchen noch frei');
    $blocked = requestAuth($bad, '', 429);
    verifyAuth(preg_match('/Retry-After: 36(?:00)|Retry-After: 3599/i', $blocked)
        && str_contains($blocked, 'gesperrt'), 'IP-Sperre ab dem zehnten Versuch');
    $pdo->exec("UPDATE $db.login_ip_failures SET attempted=NOW(6)-INTERVAL 59 MINUTE WHERE blocked_until IS NULL");
    $deadline = $pdo->query("SELECT MAX(blocked_until) FROM $db.login_ip_failures")->fetchColumn();
    foreach (['','?page=impressum','?page=datenschutz','?asset=logo','assets/logo.png','build/css/app.css','build/js/app.js'] as $url) {
        requestAuth([], $url, 429);
    }
    requestAuth($login, '', 429);
    verifyAuth($pdo->query("SELECT MAX(blocked_until) FROM $db.login_ip_failures")->fetchColumn() === $deadline,
        'IP-Sperre umfasst öffentliche Seiten und Assets ohne Verlängerung');
    $pdo->exec("UPDATE $db.login_ip_failures SET attempted=attempted-INTERVAL 1 HOUR,
        blocked_until=blocked_until-INTERVAL 1 HOUR");
    verifyAuth(str_contains(requestAuth([], 'build/css/app.css'), 'text/css')
        && str_contains(requestAuth([], 'build/js/app.js'), 'text/javascript')
        && str_contains(requestAuth([], 'assets/logo.png'), 'image/png'), 'IP-Sperre automatisch abgelaufen');
    requestAuth([], '?static=../.env', 404);
    $pdo->exec("UPDATE $db.login_ip_failures SET ip_hash=UNHEX(SHA2('ip:192.0.2.1',256)),
        attempted=NOW(6),blocked_until=NOW(6)+INTERVAL 1 HOUR WHERE blocked_until IS NOT NULL");
    $pdo->exec("DELETE FROM $db.login_attempts");
    if (!$trusted) {
        verifyAuth(str_contains(requestAuth($login + ['code'=>$code]), 'fehlgeschlagen'), 'TOTP-Replay');
    }
    verifyAuth(str_contains(requestAuth(array_replace($login, ['password'=>'wrong'])), 'fehlgeschlagen'), 'Passwortprüfung');
    verifyAuth((int) $pdo->query("SELECT COUNT(*) FROM $db.login_ip_failures WHERE ip_hash=$ipKey")->fetchColumn()
        === ($trusted ? 1 : 2), 'IP zählt Passwort- und TOTP-Fehler');
    $loginPage = requestAuth($login + ['code'=>$trusted ? '' : $codes[0][0]]);
    verifyAuth(str_contains($loginPage, '<h1>Dashboard</h1>'), 'Anmeldung');
    verifyAuth(!$pdo->query("SELECT 1 FROM $db.login_ip_failures WHERE ip_hash=$ipKey")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.login_ip_failures WHERE blocked_until>NOW()")->fetchColumn(),
        'IP-Zähler nach Anmeldung zurückgesetzt, andere IP bleibt gesperrt');
    unset($cookies['lambda_sid']);
    verifyAuth(str_contains(requestAuth(), '<h1>Dashboard</h1>'), 'Daueranmeldung');
    $oldCookies = $cookies;
    requestAuth(['action'=>'all']);
    $cookies = $oldCookies;
    verifyAuth(str_contains(requestAuth(), 'Anmelden'), 'Widerruf inklusive Daueranmeldung');
    if (!$trusted) {
        verifyAuth(str_contains(requestAuth($login + ['code'=>$codes[0][0]]), 'fehlgeschlagen'), 'Ersatzcode verbraucht');
    }
    requestAuth($bad);
    $pdo->exec("UPDATE $db.login_attempts SET failures=8,attempted=NOW()");
    verifyAuth(str_contains(requestAuth($login + ['code'=>$codes[0][2]]), 'fehlgeschlagen'), 'IP-Drosselung');
    $pdo->exec("UPDATE $db.login_attempts SET attempted=NOW()-INTERVAL 16 MINUTE");
    $key = secretAuth(requestAuth(['action'=>'login','username'=>'viewer','password'=>$password]));
    verifyAuth(str_contains(requestAuth(['action'=>'activate','code'=>$otp->getCurrentOtp($key)]), 'Ersatzcodes sichern'), 'Erstanmeldung');
    $page = requestAuth([], '?page=installations');
    verifyAuth(str_contains($page, 'Eins') && !str_contains($page, 'Zwei') && !str_contains($page, 'Systemverwaltung'), 'Mandantentrennung');
    $edit['revision'] = '2';
    $inventory = requestAuth([], '?page=installations');
    $blockedDelete = ['action'=>'delete_installation','tenant'=>1,'installation'=>1,'revision'=>2,'confirm_name'=>'Haus <A>','confirm'=>'yes'];
    verifyAuth(!str_contains($inventory, 'delete_installation')
        && str_contains(requestAuth($blockedDelete), 'keine Berechtigung zum Löschen'), 'Lesekonto darf keine Anlage löschen');
    $fixture = __DIR__ . '/lambda-trendlog-synthetic.log';
    $upload = ['action'=>'upload_logs','destination'=>'1:2','logs'=>new CURLFile($fixture)];
    verifyAuth(str_contains(requestAuth($upload), 'Keine Importberechtigung'), 'Lesekonto darf nicht importieren');
    $pdo->exec("UPDATE $db.tenant_memberships SET role_key='editor' WHERE user_id=2");
    verifyAuth(str_contains(requestAuth(['action'=>'upload_oszi','destination'=>'1:2']), 'Nur Anlagenbesitzer'),
        'Direkter Kurvenimport nur für Anlagenbesitzer');
    verifyAuth(str_contains(requestAuth($blockedDelete), 'keine Berechtigung zum Löschen'), 'Bearbeiter darf keine Anlage löschen');
    $importPage = requestAuth([], '?page=installations&tab=imports&destination=1:2');
    verifyAuth(str_contains($importPage, 'value="1:2" selected') && !str_contains($importPage, 'tab=new')
        && str_contains($importPage, 'tab=imports" aria-current="page"')
        && !str_contains(requestAuth([], '?page=installations&tab=imports&destination=2:1'), 'value="2:1"'),
        'Importziel vorausgewählt und auf berechtigte Geräte begrenzt');
    verifyAuth(str_contains(requestAuth([], '?page=imports'), 'name="logs"')
        && str_contains(requestAuth(['action'=>'apply_suggestions','destination'=>'1:2']), 'Nur Anlagenbesitzer'),
        'Bearbeiter sehen Upload ohne Übernahmerechte');
    $pdo->exec("UPDATE $db.tenant_memberships SET role_key='viewer' WHERE user_id=2");
    verifyAuth(str_contains($inventory, 'Gerät B') && !str_contains($inventory, 'Fremdes Haus')
        && !str_contains($inventory, 'tab=imports') && !str_contains($inventory, 'tab=new') && !str_contains($inventory, 'save_installation') && str_contains(requestAuth($plant), 'Keine Berechtigung'),
        'Anlagen nur lesend im eigenen Mandanten');
    verifyAuth(str_contains(requestAuth($edit, '', 403), 'nicht möglich'), 'Seitenschutz');
    verifyAuth(!str_contains(requestAuth([], '?page=settings', 403), 'name="logo"')
        && str_contains(requestAuth($website, '', 403), 'nicht möglich')
        && str_contains(requestAuth($settings, '', 403), 'nicht möglich'), 'Einstellungen nur für Systemadmins');
    $pdo->exec("UPDATE $db.tenant_memberships SET role_key='admin' WHERE user_id=2");
    verifyAuth(str_contains(requestAuth(array_replace($upload, ['destination'=>'2:1'])), 'Keine Importberechtigung'),
        'Kein mandantenfremder Import');
    verifyAuth(str_contains(requestAuth($other), 'Keine Berechtigung')
        && str_contains(requestAuth(array_replace($plant, ['name'=>'Nur lokal'])), 'Nur lokal'), 'Anlagenrechte je Mandant');
    requestAuth(['action'=>'delete_tenant','tenant'=>1,'confirm_name'=>'Eins','confirm'=>'yes'], '', 403);
    verifyAuth(str_contains(requestAuth([], '?page=account&tab=views'), 'Ansichten verwalten')
        && str_contains(requestAuth([], '?page=account&tab=guests'), 'Gastzugänge')
        && !str_contains(requestAuth([], '?page=account'), 'Meine Mandanten'), 'Anlagenbesitzer verwaltet Ansichten und Gäste im Konto');
    requestAuth(['action'=>'create_owner','name'=>'Neu','username'=>'abc','password'=>$password,'email'=>'a@example.org'], '', 403);
    foreach (['general','views','pages','tenants','system'] as $tab) {
        requestAuth([], '?page=settings&tab=' . $tab, 403);
    }
    requestAuth(['action'=>'role','target'=>2,'tenant'=>1,'role'=>'editor'], '', 403);
    verifyAuth($pdo->query("SELECT role_key FROM $db.tenant_memberships WHERE user_id=2 AND tenant_id=1")->fetchColumn() === 'admin',
        'Anlagenbesitzer hat keinen Zugriff auf Einstellungen oder Rollenänderungen');
    $pdo->exec("UPDATE $db.tenant_memberships SET role_key='viewer' WHERE user_id=2");
    foreach ([2, 1] as $tenant) {
        $pdo->exec("INSERT INTO $db.data_sources VALUES ($tenant,1,1,'trendlog');
            INSERT INTO $db.imports (tenant_id,device_id,id,source_id,sha256,archive_key,parser_version,
                header_json,tz_name,state,total_rows,accepted_rows,created_utc)
            VALUES ($tenant,1,1,1,UNHEX(SHA2('test',256)),'example','test',JSON_ARRAY(),'UTC','complete',1,1,NOW())");
        $expected = $tenant === 2 ? 'Noch keine Wärmepumpendaten' : 'Wärmepumpendaten wurden importiert';
        verifyAuth(str_contains(requestAuth(), $expected), 'Dashboard nach Import für Mandant ' . $tenant);
    }
    verifyAuth(str_contains(requestAuth(['action'=>'role','target'=>2,'tenant'=>2,'role'=>'admin'], '', 403), 'nicht möglich'), 'Fremder Schreibzugriff abgewiesen');
    $pdo->exec("UPDATE $db.users SET last_step=0 WHERE id=2");
    $pdo->exec("DELETE FROM $db.login_attempts");
    $new = bin2hex(random_bytes(10));
    verifyAuth(str_contains(requestAuth(['action'=>'password','current'=>$password,'password'=>$new,
        'code'=>$otp->getCurrentOtp($key)]), 'tab=password" aria-current="page"'), 'Passwortwechsel im Kontotab');
    requestAuth(['action'=>'logout']);
    $pdo->exec("UPDATE $db.users SET last_step=0 WHERE id=2");
    verifyAuth(str_contains(requestAuth(['action'=>'login','username'=>'viewer','password'=>$new,
        'code'=>$otp->getCurrentOtp($key)]), '<h1>Dashboard</h1>'), 'Login nach Passwortwechsel');
    $pdo->exec("DROP VIEW $db.hourly_kpis");
    $pdo->exec("DROP TABLE $db.operating_events");
    requestAuth();
    verifyAuth($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")->fetchColumn() === 29,
        'Lesekonto löst keine Schemaänderung aus');
    $pdo->exec("UPDATE $db.user_sessions SET touched=NOW()-INTERVAL 61 MINUTE WHERE user_id=2");
    verifyAuth(str_contains(requestAuth(), 'Anmelden'), 'Inaktivitätsgrenze');
    $pdo->exec("INSERT INTO $db.security_events (action_key,occurred_utc)
        VALUES ('expired_test',NOW()-INTERVAL 38 DAY),('recent_test',NOW()-INTERVAL 36 DAY)");
    $adminPage = requestAuth($login + ['code'=>$codes[0][1]]);
    verifyAuth($pdo->query("SELECT action_key FROM $db.security_events WHERE action_key IN ('expired_test','recent_test')
        ORDER BY action_key")->fetchAll(PDO::FETCH_COLUMN) === ['recent_test'], 'Datenschutz bereinigt nach konfigurierter Frist beim Login');
    verifyAuth(str_contains($adminPage, '<h1>Dashboard</h1>'), 'Erneute Admin-Anmeldung');
    verifyAuth($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")->fetchColumn() === 31,
        'Systemadmin ergänzt fehlende Tabelle und Ansicht');
    requestAuth(['action'=>'enabled','target'=>2]);
    verifyAuth(str_contains(requestAuth([], '?page=settings&tab=system'), 'Gesperrt'), 'Kontosperre');
    requestAuth(['action'=>'enabled','target'=>2]);
    requestAuth(['action'=>'role','target'=>2,'tenant'=>1,'role'=>'editor']);
    verifyAuth($pdo->query("SELECT role_key FROM $db.tenant_memberships WHERE tenant_id=1 AND user_id=2")->fetchColumn() === 'viewer', 'Keine neue Bearbeiterrolle');
    $imported = requestAuth($upload);
    $csv = "Color:;Name:;ID:\r\n31;Puffer.Puffer.Temperatur Oben;0\r\n-1;;0\r\n"
        . "31;Heizkreis.Heizkreis 1.Vorlauftemperatur;0\r\n65535;General.Ambient.Aussentemp. Mw. 1h;0\r\n\0SECRET_TRAILER";
    file_put_contents($dir . '/oszisettings.csv', $csv);
    $direct = ['action'=>'upload_oszi','destination'=>'1:2','oszi'=>new CURLFile($dir . '/oszisettings.csv')];
    $previewPage = requestAuth($direct);
    verifyAuth(str_contains($previewPage, 'Kurvenvorschau') && str_contains($previewPage, 'Leerplatz')
        && str_contains($previewPage, 'gültige Messminuten')
        && str_contains($previewPage, 'name="slot_1"') && str_contains($previewPage, 'name="slot_3"')
        && str_contains($previewPage, 'name="slot_4"') && !str_contains($previewPage, 'SECRET_TRAILER')
        && preg_match('/name="preview" value="(\w+)"/', $previewPage, $token), 'Direkter Upload mit Kurvenvorschau');
    $confirm = ['action'=>'save_oszi','destination'=>'1:2','preview'=>$token[1],'new_title'=>'Regler','slot_1'=>'yes','slot_3'=>'yes'];
    verifyAuth(str_contains(requestAuth(['destination'=>'1:1'] + $confirm), 'Keine gültige Vorschau'), 'Kurvenvorschau ist gerätegebunden');
    verifyAuth(str_contains($imported, 'Neue Logs: 1') && str_contains($imported, 'name="circuits"'), 'Tageslog und Vorschlag');
    verifyAuth(gzdecode(file_get_contents(glob($archive . '/1/*.gz')[0])) === file_get_contents($fixture), 'Verlustfreies Archiv');
    $usage = requestAuth([], '?page=settings&tab=system&storage=1');
    verifyAuth(str_contains($usage, 'Datenbank mit Indizes') && str_contains($usage, 'Erfasste Dateien · 1</p>')
        && !str_contains($usage, $archive), 'Speicherbelegung für Plattform-Admin ohne Archivpfade');
    $apply = ['action'=>'apply_suggestions','destination'=>'1:2','revision'=>1,'circuits'=>'Heizkreis 1'];
    verifyAuth(str_contains(requestAuth(array_replace($apply, ['circuits'=>'manipuliert'])), 'aktuelle Vorschläge'), 'Vorschlag validieren');
    verifyAuth(str_contains(requestAuth($apply), 'Angaben übernommen') && str_contains(requestAuth($apply), 'inzwischen geändert'),
        'Bestätigte Übernahme und Revisionsschutz');
    $snapshot = json_decode($pdo->query("SELECT snapshot FROM $db.installation_revisions WHERE tenant_id=1 AND device_id=2 ORDER BY revision DESC LIMIT 1")->fetchColumn(), true);
    verifyAuth($snapshot['circuits'] === 'Heizkreis 1' && $snapshot['circuit_count'] === '2'
        && $snapshot['dhw_litres'] === '250' && $snapshot['buffer_present'] === 'no', 'Modulnamen bleiben getrennt von Stammdaten');
    $cardsPage = requestAuth([], '?view=cards&period=custom&start=2000-01-01&end=2000-01-01');
    verifyAuth(str_contains($cardsPage, 'class="plant-node"')
        && strpos($cardsPage, 'class="plant-diagram"') < strpos($cardsPage, 'class="description-list"')
        && !str_contains($cardsPage, 'Zeitzone der Anlage'), 'Anlagenschema vor den Angaben ohne Zeitzonenzeile');
    verifyAuth(str_contains($cardsPage, 'data-widget="installation"') && str_contains($cardsPage, '<dl class="description-list">')
        && str_contains($cardsPage, '>Haus B</dd>') && str_contains($cardsPage, '>Ja · 250 l</dd>')
        && str_contains($cardsPage, '>Nein</dd>') && !str_contains($cardsPage, 'Fremdes Haus'), 'Anlagenwidget mit Speicherangaben und Mandantentrennung');
    verifyAuth(substr_count($cardsPage, 'data-widget="') === 12 && !str_contains($cardsPage, 'class="widget-range"')
        && str_contains($cardsPage, 'data-widget="ratioHeating" data-width="4"')
        && str_contains($cardsPage, 'data-widget="totalCost" data-width="3"')
        && !str_contains($cardsPage, 'SCOP'), 'Elf einzelne Kennkarten mit Dashboard-Zeitraum und Anlage');
    verifyAuth(!str_contains($cardsPage, 'data-widget="ratioFrost"') && !str_contains($cardsPage, 'data-widget="ratioWarm"'),
        'Kennkarten ohne passende Temperaturdaten ausblenden');
    $cardHelp = [];
    foreach ([...Xwolf\Lambda\DashboardViews::GAUGES, ...Xwolf\Lambda\DashboardViews::TILES] as $card) {
        verifyAuth(preg_match('~id="info-' . $card . '"[^>]*>(.*?)</dialog>~s', $cardsPage, $dialog)
            && preg_match('~<p>([^<]+)</p>~', $dialog[1], $paragraph) && substr_count($dialog[1], '<p>') === 1,
            'Einzelner Infotext für ' . $card);
        $cardHelp[] = $paragraph[1];
    }
    verifyAuth(count(array_unique($cardHelp)) === 11, 'Kennkarten haben elf unterschiedliche Berechnungshinweise');
    verifyAuth(substr_count($cardsPage, 'class="gauge"') === 3 && substr_count($cardsPage, 'class="stat-tile"') === 8
        && substr_count($cardsPage, 'class="tick"') === 15 && substr_count($cardsPage, '<clipPath id="segments-') === 3
        && str_contains($cardsPage, 'Skala 0 bis 8') && str_contains($cardsPage, 'class="gauge-number">4,00')
        && str_contains($cardsPage, 'class="pointer" transform="rotate(0 165 150)')
        && str_contains($cardsPage, 'Ø 0,420 €/kWh') && str_contains($cardsPage, 'Laufzeit Heizen'), 'Arbeitszahl Kennkarten, Skalierung und Stromtarif');
    $temperatures = requestAuth([], '?period=custom&start=2000-01-01&end=2000-01-01');
    verifyAuth(str_contains($temperatures, 'Temperaturverlauf') && str_contains($temperatures, 'WP-Vorlauf')
        && str_contains($temperatures, 'WP-Rücklauf') && str_contains($temperatures, '5,00 *')
        && str_contains($temperatures, '30,00 *') && str_contains($temperatures, '27,00 *')
        && substr_count($temperatures, 'data-value=') === 72, 'Temperaturwerte, Teilstunden und Datenlücken');
    $lines = requestAuth([], '?period=custom&start=2000-01-01&end=2000-01-01&curves[]=circuit_flow'
        . '&curves[]=circuit_target&curves[]=buffer_top&curves[]=dhw_bottom&curves[]=invalid');
    verifyAuth(substr_count($lines, 'data-value=') === 96 && str_contains($lines, '26,00 *')
        && str_contains($lines, '28,00 *') && str_contains($lines, 'Brauchwasser · unten</th>')
        && str_contains($lines, 'Puffer · oben</th>') && !str_contains($lines, 'WP-Vorlauf</th>')
        && str_contains($lines, 'curves%5B0%5D=circuit_flow'), 'Temperaturauswahl und Erhalt beim Zeitraumwechsel');
    $zip = new ZipArchive();
    $statistics = requestAuth([], '?view=all&period=custom&start=2000-01-01&end=2000-01-01');
    foreach (['outdoor'=>'5,00', 'spread'=>'3,00', 'defrost'=>'0,00'] as $name => $reading) {
        verifyAuth((bool) preg_match('~data-widget="' . $name . '".*?class="metric-value">\s*' . $reading . '~s',
            $statistics), 'Messwert für ' . $name);
    }
    verifyAuth(str_contains(requestAuth([], '?view=pump&period=custom&start=2000-01-01&end=2000-01-01'), '42 ct/kWh'),
        'Strompreis vor dem Tarifwechsel');
    $batch = $dir . '/batch.zip';
    $zip->open($batch, ZipArchive::CREATE);
    $raw = file_get_contents($fixture);
    $zip->addFromString('logs/a.log', $raw);
    $zip->addFromString('logs/b.LOG', str_replace('01.01.2000', '02.01.2000', $raw));
    $zip->addFromString('@hds_konfig/oszisettings.csv', $csv);
    $zip->addFromString('logs/overlap.log', $raw . "\n");
    $zip->addFromString('logs/conflict.log', str_replace('5.0;', '9.0;', $raw));
    $zip->close();
    $upload['logs'] = new CURLFile($batch);
    $summary = requestAuth($upload);
    verifyAuth(str_contains($summary, 'oszisettings.csv erkannt') && str_contains($summary, 'name="slot_3"')
        && !str_contains($summary, 'SECRET_TRAILER'), 'ZIP liefert Kurvenvorschau');
    verifyAuth(str_contains($summary, 'Neue Logs: 3') && str_contains($summary, 'Bereits vorhanden: 1')
        && str_contains($summary, 'Ungültige Logs: 0') && !str_contains($summary, 'Doppelte Minuten: 0'), 'ZIP und Überschneidung');
    verifyAuth((bool) $pdo->query("SELECT 1 FROM $db.import_issues WHERE issue_code='conflict'")->fetchColumn()
        && str_contains(requestAuth($upload), 'Bereits vorhanden: 4'), 'Konflikt und Wiederimport');
    $zip->open($batch, ZipArchive::OVERWRITE);
    $zip->addFromString('../test.log', $raw);
    $zip->close();
    verifyAuth(str_contains(requestAuth($upload), 'Unsicherer'), 'ZIP-Pfad abgelehnt');
    $count = $pdo->query("SELECT COUNT(*) FROM $db.imports")->fetchColumn();
    foreach (['other.csv'=>'text','child.zip'=>'data','file.php'=>'text','fake.log'=>'wrong',
        'extra.log'=>$raw . "\n<?php ?>", 'header.log'=>str_replace('Ambient', '<tag>', $raw),
        'binary.log'=>$raw . "\0"] as $name => $contents) {
        $zip->open($batch, ZipArchive::OVERWRITE);
        $zip->addFromString('first.log', str_replace('01.01.2000', '04.01.2000', $raw));
        $zip->addFromString($name, $contents);
        $zip->close();
        verifyAuth(str_contains(requestAuth($upload), 'Abbruch') &&
            $pdo->query("SELECT COUNT(*) FROM $db.imports")->fetchColumn() === $count, 'ZIP vorab abgelehnt ' . $name);
    }
    require __DIR__ . '/fold-fixture.php';
    $zip->open($batch, ZipArchive::OVERWRITE);
    $zip->addEmptyDir('logs');
    $zip->addFromString('@hds_konfig/oszisettings.csv', "ignored\0");
    $zip->addFromString('logs/time.log', foldFixture());
    $zip->close();
    $fold = requestAuth($upload);
    verifyAuth(str_contains($fold, 'oszisettings.csv nicht übernommen') && !str_contains($fold, 'Kurvenvorschau'),
        'Ungültige Kurvendatei blockiert Tageslogs nicht');
    verifyAuth(str_contains($fold, 'Abgeleitete Winterzeitstunden: 1') && str_contains($fold, 'UTC-Stunden'), 'Zeitumstellung und Begleitdatei');
    $hour = $pdo->query("SELECT * FROM $db.hourly_metrics WHERE tenant_id=1 AND device_id=2 AND hour_utc='2024-10-27 01:00:00'")->fetch();
    verifyAuth($hour && $hour['observed_s'] == 3600 && $hour['heat_positive_ws'] == 14400000
        && ($hour['quality_flags'] & 8) && $hour['electric_s'] == 0, 'Abgeleitete Stunde');
    verifyAuth(!$pdo->query("SELECT 1 FROM $db.hourly_metrics WHERE tenant_id<>1 OR device_id<>2")->fetchColumn(), 'Stunden je Gerät');
    verifyAuth((bool) $pdo->query("SELECT 1 FROM $db.hourly_metrics WHERE quality_flags & 4")->fetchColumn(), 'Konflikt markiert');
    $repeat = requestAuth($upload);
    verifyAuth(str_contains($repeat, 'Neu berechnet: 0 UTC-Stunden'), 'Aggregation überspringt unverändertes Archiv');
    $baseline = [];
    foreach (['hourly_metrics','operating_events'] as $table) {
        $baseline[$table] = $pdo->query("SELECT * FROM $db.$table ORDER BY 1,2,3,4,5,6")->fetchAll();
    }
    $pdo->exec("UPDATE $db.aggregation_state SET calc_version=0");
    verifyAuth(str_contains(requestAuth($upload), 'Neu berechnet: '), 'Aggregation nach Versionswechsel');
    foreach ($baseline as $table => $rows) {
        verifyAuth($pdo->query("SELECT * FROM $db.$table ORDER BY 1,2,3,4,5,6")->fetchAll() === $rows,
            'Aggregation entspricht Vollaufbau ' . $table);
    }
    $home = requestAuth();
    verifyAuth(!str_contains($home, 'name="series"') && !str_contains($home, 'Haus B · Gerät B')
        && str_contains($home, '<legend>Zeitraum</legend>') && str_contains($home, '>Aktualisieren</button>')
        && str_contains($home, 'Arbeitszahl'), 'Direkte Statistik ohne Geräteauswahl');
    verifyAuth(str_contains($home, 'name="period" value="month" checked')
        && str_contains(requestAuth([], '?page=settings'), 'value="month" selected>30 Tage'), 'Standardzeitraum 30 Tage');
    $changePeriod = ['revision'=>'4'] + $settings;
    verifyAuth(str_contains(requestAuth($changePeriod + ['default_period'=>'custom']), 'gültigen Standardzeitraum'),
        'Standardzeitraum ohne Datumsangaben absichern');
    requestAuth($changePeriod + ['default_period'=>'week']);
    verifyAuth(str_contains(requestAuth(), 'name="period" value="week" checked')
        && str_contains(requestAuth([], '?period=day'), 'name="period" value="day" checked'),
        'Standardzeitraum speichern und explizite Auswahl bevorzugen');
    requestAuth(['revision'=>'5','default_period'=>'month'] + $settings);
    $widgets = requestAuth([], '?period=day');
    verifyAuth(substr_count($widgets, 'class="widget-info"') === 6
        && !str_contains($widgets, 'data-move') && !str_contains($widgets, 'data-span')
        && !str_contains($widgets, 'data-layout'), 'Dashboard ohne Layoutsteuerung');
    verifyAuth(substr_count($widgets, 'class="widget metric ') === 4 && !str_contains($widgets, 'Haus B')
        && str_contains($widgets, 'Nicht berechenbar') && str_contains($widgets, '4,07 kWh')
        && str_contains($widgets, '1.378 min') && str_contains(strip_tags($widgets), '4,31 %'), 'Dashboard mit Datenlücke und fehlender Aufnahme');
    verifyAuth(str_contains(requestAuth([], '?period=all'), 'Messwerte und Datenqualität')
        && str_contains(requestAuth([], '?period=month'), 'Arbeitszahl')
        && str_contains(requestAuth([], '?period=week&series=2:2:1'), 'Auswahl ist nicht verfügbar'),
        'Dashboard-Filter und fremde Reihe');
    $custom = '?series=1:2:1&period=custom&start=';
    $water = requestAuth([], '?view=water');
    $allWidgets = requestAuth([], '?view=all');
    preg_match_all('~class="widget-range" id="range-([^"]+)"~', $allWidgets, $rangeIds);
    $expectedRanges = ['temperatures','intervals','heatmap','operations','bufferPower','sourceDelta','lift','hotGas','defrostClimate','cycleLengths'];
    verifyAuth(count($rangeIds[1]) === 10 && !array_diff($expectedRanges, $rangeIds[1])
        && str_contains($allWidgets, '<h2 id="interval-title">Messwerte und Datenqualität im Detail</h2>')
        && !str_contains($allWidgets, '<summary>Messwerte und Datenqualität'), 'Zeitfilter und offene Detailtabelle');
    verifyAuth(!str_contains($allWidgets, '?view=storage') && str_contains($allWidgets, 'data-widget="operations"')
        && str_contains($allWidgets, 'data-widget="bufferPower"'), 'Betriebszeiten und optionale Pufferansicht');
    foreach (['yes','no'] as $setting) {
        $pdo->exec("UPDATE $db.installation_revisions SET snapshot=JSON_SET(snapshot,'$.buffer_present','$setting')
            WHERE tenant_id=1 AND device_id=2 ORDER BY revision DESC LIMIT 1");
        $storage = requestAuth([], '?view=storage');
        verifyAuth(str_contains($storage, 'data-widget="bufferPower"') === ($setting === 'yes'), 'Pufferansicht ' . $setting);
    }
    verifyAuth(str_contains($allWidgets, 'data-widget="dailyHeating"') && str_contains($allWidgets, 'Keine auswertbaren Tageswerte vorhanden.')
        && str_contains(requestAuth([], '?view=heating&period=custom&start=2000-01-02&end=2000-01-02'), 'class="daily-legend"')
        && !str_contains($allWidgets, 'id="range-dailyHeating"'), 'Tagesdiagramm im Dashboardzeitraum');
    verifyAuth(str_contains($allWidgets, 'data-widget="alerts"') && str_contains($allWidgets, 'class="alert-head"')
        && str_contains($allWidgets, '</html>') && !str_contains($allWidgets, 'nicht gestartet werden'), 'AlertList im Dashboard');
    $reports = requestAuth([], '?view=reports&range[monthly]=year:2000&range[annual]=year:2024');
    verifyAuth(str_contains($reports, 'data-export-report="2000"') && str_contains($reports, 'value="year:2024" selected'),
        'Vergleich unterschiedlicher Berichtsjahre');
    $diagnosis = requestAuth([], '?view=pump&range[lift]=month');
    foreach (['sourceDelta','lift','hotGas','defrostClimate','cycleLengths'] as $card) {
        verifyAuth(str_contains($diagnosis, 'data-widget="' . $card . '"'), 'Diagnose ' . $card);
    }
    verifyAuth(str_contains(requestAuth([], '?view=heating'), 'data-widget="defrostClimate"')
        && str_contains(requestAuth([], '?view=reports'), 'data-widget="cycleLengths"'), 'Diagnose in Fachansichten');
    verifyAuth(str_contains($allWidgets, '<small>(27.10.2024)</small>')
        && str_contains($allWidgets, '<small>(26.10.2024)</small>')
        && str_contains($allWidgets, '<small>(Okt 2024)</small>')
        && str_contains($allWidgets, '<small>(2024)</small>'), 'Vergleich mit Datumszeilen in Profilzeit');
    $different = requestAuth([], '?period=day&range[net]=currentSeason&range[coverage]=fortnight&range[intervals]=week&range[temperatures]=month');
    $annual = requestAuth([], '?period=year&year=2024&range[intervals]=year:2000&range[temperatures]=year:2024');
    verifyAuth(str_contains($annual, '<select name="range[intervals]"') && str_contains($annual, 'value="year:2000" selected')
        && str_contains($annual, 'value="year:2024" selected') && str_contains($annual, '01.01.2000 00:00')
        && str_contains(requestAuth([], '?range[intervals]=year:1999'), 'verfügbares Kalenderjahr'),
        'Unabhängige Widgetjahre und ungültiges Jahr');
    verifyAuth(str_contains($different, 'id="temperature-plot" data-date-only')
        && !str_contains($temperatures, 'data-date-only')
        && !str_contains(requestAuth([], $custom . '2024-10-01&end=2024-10-29'), 'data-date-only')
        && str_contains(requestAuth([], $custom . '2024-10-01&end=2024-10-30'), 'data-date-only'),
        'Temperaturachse nach Widgetzeitraum und Kalendertagen');
    verifyAuth(!str_contains($different, 'Keine laufende Heizperiode im Datenbestand.')
        && !str_contains($different, 'range[net]') && !str_contains($different, 'range[coverage]')
        && !str_contains($different, '20.098 min') && substr_count($different, 'data-value=') === 720
        && str_contains($different, 'range%5Bintervals%5D=week'), 'Dashboardzeitraum für Kennzahlen trotz alter Widgetfilter');
    requestAuth([], '?range[ratio][]=bad&range[status_buffer]=month', 400);
    verifyAuth(str_contains(requestAuth([], '?range[intervals]=lastSeason'), 'Keine abgeschlossene Heizperiode')
        && str_contains(requestAuth([], '?range[intervals]=lastMonth'), 'keine Stundenwerte')
        && !str_contains(requestAuth([], '?range[ratio]=bad&range[status_buffer]=month'), 'name="range['),
        'Fehlende Zeiträume und ungültige Widgetfilter');
    verifyAuth(str_contains($allWidgets, 'data-widget="annual"') && str_contains($allWidgets, 'data-widget="monthly"')
        && str_contains($allWidgets, 'data-widget="comparison"') && substr_count($allWidgets, '>CSV</button>') === 3
        && str_contains($allWidgets, 'data-export-report="2024-10-27"')
        && str_contains($allWidgets, '<caption>Wärmepumpe gesamt</caption>')
        && !str_contains($allWidgets, '<caption>Kühlen</caption>')
        && str_contains($allWidgets, '<th scope="row">Summe</th>') && !str_contains($allWidgets, 'data-column="Kühlen · ')
        && str_contains($allWidgets, 'Letzter Messtag'), 'Vergleich, Monatsbilanz und Jahresverbrauch');
    verifyAuth(substr_count($allWidgets, '<dialog class="widget-dialog"') === 53
        && substr_count($allWidgets, 'aria-haspopup="dialog"') === 53
        && str_contains($allWidgets, 'id="info-ratio"') && str_contains($allWidgets, 'Strom des Heizstabs')
        && !str_contains($water, 'elektrische Messgrenze') && !str_contains($allWidgets, 'Messgrenze ist unbestätigt'),
        'Widgetdialoge und zugeordnete Stromhinweise');
    verifyAuth(str_contains($water, 'data-widget="water"') && str_contains($water, 'data-widget="charge"')
        && !str_contains($water, 'data-widget="net"') && substr_count($allWidgets, 'data-widget="') === 53
        && str_contains(requestAuth([], '?view=heating'), 'data-widget="heating"')
        && substr_count(requestAuth([], '?view=pump'), 'data-widget="') === 17, 'Dashboardansichten mit Statuskarten');
    $pie = requestAuth([], '?view=pump&period=custom&start=2000-01-02&end=2000-01-02&range[powerParts]=week');
    verifyAuth(str_contains($pie, 'data-widget="powerModes"') && str_contains($pie, 'class="pie-plot"')
        && str_contains($pie, 'data-widget="powerParts"') && !str_contains($pie, 'range[powerParts]')
        && str_contains($allWidgets, 'Keine gültige WP-Stromaufnahme vorhanden.'), 'Stromdiagramme mit Dashboardzeitraum');
    verifyAuth(str_contains(requestAuth([], '?page=installations'), 'name="watts_circuit_1" value="35"'), 'Wattwert nach Übernahme der Modulnamen erhalten');
    verifyAuth(str_contains($pie, 'data-widget="costModes"') && str_contains($pie, 'data-widget="costParts"')
        && str_contains($pie, '21 ct/kWh') && str_contains($pie, 'Ab 02.01.2000') && str_contains($pie, '22:15 – 06:30 Uhr') && str_contains($pie, ' €'),
        'Kostenwidgets und Tarife nach Übernahme der Modulnamen');
    verifyAuth(str_contains(requestAuth([], '?page=installations'), 'name="valid_from_1" value="2000-01-02"')
        && !str_contains($pie, '42 ct/kWh'), 'Sortierte Tarifhistorie nach Import und Preis im späteren Zeitraum');
    $editor = requestAuth([], '?page=settings&tab=views');
    verifyAuth(!str_contains($allWidgets, 'view-options') && !str_contains($allWidgets, 'save_view')
        && substr_count($editor, 'data-move="up"') === 53 && substr_count($editor, 'data-move="down"') === 53
        && str_contains($editor, 'Ansichten verwalten') && substr_count($editor, 'name="width_') === 53,
        'Ansichtenverwaltung ausschließlich im Einstellungstab');
    foreach (['outdoor','spread','load','defrost','buffer'] as $card) {
        verifyAuth(str_contains($allWidgets, 'data-widget="' . $card . '"'), 'Trendlog-Widget ' . $card);
    }
    $current = requestAuth([], '?view=status&period=custom&start=2000-01-01&end=2000-01-01');
    $emptyYear = requestAuth([], '?view=status&uptime_year=2001');
    verifyAuth(substr_count($current, 'class="uptime-day ') === 366 && str_contains($current, 'class="uptime-day normal"')
        && str_contains($current, '29.02.2024') && substr_count($emptyYear, 'class="uptime-day missing"') === 365
        && str_contains($emptyYear, 'Keine auswertbaren Zustände')
        && !str_contains(requestAuth([], '?view=status&series=2:2:1'), 'uptime-chart'), 'UptimeBar Jahreswahl und Mandantenschutz');
    verifyAuth(substr_count($current, 'class="widget status-card"') === 6
        && str_contains($current, '27.10.2024 03:00') && str_contains($current, 'Regelung (7)')
        && str_contains($current, '25,00 °C') && str_contains($current, '4,00 kW')
        && !str_contains($current, 'name="period"') && !str_contains($current, 'data-widget="net"')
        && !str_contains(requestAuth([], '?view=status&series=2:2:1'), 'Regelung (7)'), 'Status der letzten berechtigten Messminute');
    $edit = ['action'=>'save_view','view'=>'standard','view_series'=>'1:2:1','revision'=>'0','view_id'=>'0',
        'width_ratio'=>'3','visible_ratio'=>'yes','width_net'=>'4','visible_net'=>'yes','width_heatmap'=>'6'];
    verifyAuth(str_contains(requestAuth(['mode'=>'save','visible_ratio'=>'','visible_net'=>''] + $edit),
        'Bitte mindestens ein Widget auswählen'), 'Leere Ansicht abweisen');
    verifyAuth(str_contains(requestAuth(['mode'=>'save','width_ratio'=>'12'] + $edit), 'Ungültige Widgetbreite')
        && str_contains(requestAuth(['mode'=>'save','width_net'=>'12'] + $edit), 'Ungültige Widgetbreite'),
        'Arbeitszahl und Energie lehnen volle Breite ab');
    verifyAuth(str_contains(requestAuth(['mode'=>'save','width_intervals'=>'3'] + $edit), 'Ungültige Widgetbreite')
        && str_contains(requestAuth(['mode'=>'save','view_series'=>'2:2:1'] + $edit), 'Messreihe ist nicht verfügbar'),
        'Ansichten prüfen Breiten und Berechtigungen');
    requestAuth(['mode'=>'copy','new_title'=>'Test <Layout>'] + $edit);
    $guestData = ['action'=>'add_guest','choice'=>'1:2:1:1','email'=>'guest@example.org','password'=>bin2hex(random_bytes(12))];
    $guestPage = requestAuth($guestData);
    verifyAuth(str_contains($guestPage, 'Gastzugang angelegt') && preg_match('/guest=([0-9a-f]{32})/', $guestPage, $link),
        'Gast für eigene Ansicht angelegt');
    $ownerCookies = $cookies;
    $ownerCsrf = $csrf;
    $cookies = [];
    verifyAuth(str_contains(requestAuth([], '?guest=' . $link[1]), 'Gastanmeldung'), 'Persönlicher Gastlink');
    $guestLogin = ['action'=>'guest_login','invitation'=>$link[1]] + $guestData;
    verifyAuth(str_contains(requestAuth(['password'=>'falsch'] + $guestLogin), 'fehlgeschlagen'), 'Gastpasswort wird geprüft');
    $guestDashboard = requestAuth($guestLogin);
    verifyAuth(str_contains($guestDashboard, 'Test &lt;Layout&gt;') && substr_count($guestDashboard, 'data-widget="') === 2
        && !str_contains($guestDashboard, 'page=account') && !str_contains($guestDashboard, 'page=installations')
        && str_contains(requestAuth([], '?period=week'), 'value="week" checked'), 'Gast sieht nur zugewiesene Widgets und darf Zeitraum wechseln');
    foreach (['?page=settings','?page=installations','?page=account','?view=all','?series=1:1:1','?sensor=flow'] as $url) {
        requestAuth([], $url, 403);
    }
    requestAuth($edit, '', 403);
    requestAuth($upload, '', 403);
    $guestCookies = $cookies;
    $cookies = $ownerCookies;
    $csrf = $ownerCsrf;
    verifyAuth(str_contains(requestAuth(['action'=>'remove_guest','invitation'=>$link[1],'confirm'=>'yes']), 'Gastzugang widerrufen'),
        'Gastzugang widerrufen');
    $cookies = $guestCookies;
    verifyAuth(str_contains(requestAuth(), 'Anmelden'), 'Gast nach Widerruf abgemeldet');
    $cookies = $ownerCookies;
    $csrf = $ownerCsrf;
    requestAuth($guestData);
    $copy = requestAuth([], '?view=v1');
    verifyAuth(str_contains($copy, 'Test &lt;Layout&gt;') && substr_count($copy, 'data-widget="') === 2
        && str_contains($copy, 'data-widget="ratio" data-width="3"')
        && strpos($copy, 'data-widget="ratio"') < strpos($copy, 'data-widget="net" data-width="4"'),
        'Eigene Ansicht mit Reihenfolge und Breite');
    $pdo->exec("UPDATE $db.dashboard_widgets SET grid_span=12 WHERE dashboard_id=1 AND widget_type='ratio'");
    verifyAuth(str_contains(requestAuth([], '?view=v1'), 'data-widget="ratio" data-width="6"'),
        'Alte volle Arbeitszahlbreite auf die Hälfte begrenzen');
    $pdo->exec("UPDATE $db.dashboard_widgets SET widget_type=CASE widget_type WHEN 'ratio' THEN 'scop'
        WHEN 'heatmap' THEN 'statTiles' ELSE widget_type END WHERE dashboard_id=1");
    $legacy = requestAuth([], '?view=v1');
    verifyAuth(substr_count($legacy, 'data-widget="') === 4 && str_contains($legacy, 'data-widget="ratioHeating"')
        && !str_contains($legacy, 'data-widget="totalCost"')
        && strpos($legacy, 'data-widget="ratioTotal"') < strpos($legacy, 'data-widget="net"'), 'Kennkarten übernehmen Reihenfolge und Sichtbarkeit alter Gruppen');
    $own = ['view'=>'v1','view_id'=>'1','revision'=>'1'] + $edit;
    verifyAuth(str_contains(requestAuth(['mode'=>'save','title'=>'Neue Ansicht','width_totalCost'=>'12'] + $own),
        'Ungültige Widgetbreite'), 'Kennkarten lehnen volle Breite ab');
    requestAuth(['mode'=>'save','title'=>'Neue Ansicht','width_totalCost'=>'6','visible_totalCost'=>'yes','visible_ratio'=>'','visible_heatmap'=>'yes'] + $own);
    $changed = requestAuth([], '?view=v1');
    verifyAuth(str_contains($changed, 'data-widget="totalCost" data-width="6"') && !str_contains($changed, 'data-widget="ratio"') && str_contains($changed, 'data-widget="heatmap" data-width="6"')
        && str_contains(requestAuth(), 'data-widget="ratio"'), 'Widgets je Ansicht hinzufügen und deaktivieren');
    verifyAuth(str_contains(requestAuth([], '?page=settings&tab=views&view=v1'), 'value="Neue Ansicht"')
        && str_contains(requestAuth(['mode'=>'remove','confirm'=>'yes'] + $own), 'Ansicht wurde geändert'), 'Umbenennen und Versionsprüfung');
    requestAuth(['mode'=>'remove','confirm'=>'yes','revision'=>'2'] + $own);
    verifyAuth(!str_contains(requestAuth(), '?view=v1') && !$pdo->query("SELECT 1 FROM $db.guest_access")->fetchColumn(), 'Eigene Ansicht samt Gastzugang entfernt');
    requestAuth(['mode'=>'save','view'=>'all','visible_net'=>''] + $edit);
    $filtered = requestAuth([], '?view=all');
    verifyAuth(!str_contains($filtered, 'data-widget="net"') && str_contains($filtered, 'data-widget="ratio"')
        && substr_count(requestAuth([], '?page=settings&tab=views&view=all'), 'name="visible_') === 53,
        'Auch Alle Widgets lässt sich anpassen');
    $reset = ['action'=>'save_view','view_series'=>'1:2:1','mode'=>'reset_defaults'];
    verifyAuth(str_contains(requestAuth($reset), 'Zurücksetzen bestätigen'), 'Reset braucht Bestätigung');
    requestAuth(['confirm'=>'yes'] + $reset);
    verifyAuth(str_contains(requestAuth([], '?view=all'), 'data-widget="net"'), 'Reset aller Vorgaben');
    verifyAuth(str_contains(requestAuth($confirm), 'Keine gültige Vorschau'), 'Abgelaufene Kurvenvorschau abweisen');
    preg_match('/name="preview" value="(\w+)"/', requestAuth($direct), $token);
    $saved = requestAuth(['preview'=>$token[1]] + $confirm);
    $graph = requestAuth([], '?view=v1&period=custom&start=2000-01-02&end=2000-01-02');
    verifyAuth(str_contains($saved, 'Neue Kurvenansicht öffnen') && str_contains($graph, 'Regler')
        && substr_count($graph, 'data-value=') === 48 && str_contains($graph, 'Puffer · oben</th>')
        && strpos($graph, 'Puffer · oben</th>') < strpos($graph, 'Heizkreis 1 · Vorlauf</th>')
        && str_contains(requestAuth($direct), 'Unterschiede auf Platz 4'), 'Kurvenansicht, Reihenfolge und Wiederimport');
    verifyAuth(str_contains($widgets, 'name="season"') && str_contains($widgets, 'Keine Heizperiode erkannt'),
        'Heizperiodenauswahl schon vor dem Umschalten vorhanden');
    verifyAuth(str_contains(requestAuth([], '?series=1:2:1&period=year&year=2024'), '01.01.2024 bis einschließlich')
        && str_contains(requestAuth([], '?series=1:2:1&period=year&year=1999'), 'verfügbares Kalenderjahr')
        && str_contains(requestAuth([], '?series=1:2:1&period=season'), 'Keine Heizperiode'), 'Kalenderjahr und fehlende Heizperiode');
    $single = requestAuth([], $custom . '2024-10-27&end=2024-10-27');
    verifyAuth(str_contains($single, 'Keine Werte vorhanden') && !str_contains($single, 'type="checkbox" name="curves[]" value="return"')
        && str_contains($single, 'type="checkbox" name="curves[]" value="circuit_1_2"')
        && !str_contains($single, 'WP-Rücklauf</th>'), 'Temperaturauswahl nach Zeitraum und Archivwerten');
    $second = requestAuth([], $custom . '2024-10-27&end=2024-10-27&curves[]=circuit_1_2');
    verifyAuth(str_contains($second, 'Heizkreis 2 · Rücklauf</th>') && str_contains($second, 'data-value="22"')
        && substr_count($second, 'data-value=') === 25, 'Zweiter Heizkreis aus dem Minutenarchiv');
    verifyAuth(str_contains(requestAuth([], $custom . '2000-01-01&end=2000-01-01&view=heating&sensor=flow'),
        'Für diesen Sensor'), 'Heatmap schließt widersprüchliche Minuten aus');
    $map = requestAuth([], $custom . '2000-01-02&end=2000-01-02&view=heating&sensor=flow');
    verifyAuth(str_contains($map, 'class="shade-51"') && str_contains($map, 'type="radio" name="sensor" value="dhw_top"')
        && !str_contains($map, 'type="checkbox" name="curves[]" value="circuit_1_1"'), 'Heatmap feste Farbe, Nullwert und fehlender Archivkanal');
    $independent = requestAuth([], $custom . '2000-01-02&end=2000-01-02&view=heating&range[heatmap]=year:2024');
    verifyAuth(!str_contains($independent, 'type="radio" name="sensor" value="dhw_top"')
        && str_contains($independent, 'type="checkbox" name="curves[]" value="dhw_top"')
        && str_contains($independent, 'Warmwasser · oben · Keine Werte vorhanden'), 'Unabhängige Temperaturzeiträume');
    verifyAuth(str_contains($map, 'id="heatmap-grid"') && str_contains($map, 'value="flow" checked')
        && str_contains($map, 'aria-label="30,00 °C · ') && str_contains($map, 'class="shade-empty"')
        && str_contains($map, 'sensor=flow'), 'Heatmap mit Messwert, Lücke und Sensorwahl');
    requestAuth([], '?view=heating&sensor[]=bad', 400);
    verifyAuth(str_contains(requestAuth([], '?view=heating&sensor=dhw_top&period=day'), 'Für diesen Sensor')
        && str_contains(requestAuth([], '?view=heating&sensor=bad'), 'value="flow" checked')
        && str_contains(requestAuth([], '?view=heating&period=day&sensor=flow&range[heatmap]=fortnight'), 'Letzte 14 Tage')
        && !str_contains(requestAuth([], '?view=heating&series=2:2:1'), 'id="heatmap-grid"'), 'Heatmap Zeitfilter, fehlender Sensor und Mandantenschutz');
    verifyAuth(str_contains($single, '1.438 min') && str_contains($single, '02:00 (1)')
        && str_contains($single, '02:00 (2)') && !preg_match('/\bCE(S)?T\b/', $single)
        && str_contains($single, '4,07 kWh'), 'Einzelner Herbsttag mit 25 Stunden');
    $profile = ['action'=>'profile','email'=>'new@example.org','display_name'=>'<Test>'];
    $account = requestAuth($profile + ['timezone'=>'America/New_York']);
    $ny = requestAuth([], $custom . '2024-10-26&end=2024-10-26');
    verifyAuth(str_contains($ny, '26.10.2024 21:00') && str_contains($ny, '4,07 kWh')
        && str_contains($account, '<option value="America/New_York" selected>New York</option>')
        && !str_contains($account, ' UTC') && !str_contains($ny, 'Europe/Berlin'),
        'Profilzeitzone mit Datumswechsel bei unveränderter Anlagenzeit');
    requestAuth($profile + ['timezone'=>'Europe/Berlin']);
    $range = requestAuth([], $custom . '2024-10-26&end=2024-10-27');
    verifyAuth(str_contains($range, '2.878 min') && str_contains($range, '4,07 kWh')
        && str_contains($range, '27.10.2024 00:00'), 'Endtag inklusive und lokale Tagesgrenze');
    verifyAuth(str_contains(requestAuth([], $custom . '2024-10-28&end=2024-10-28'), 'keine Stundenwerte')
        && str_contains(requestAuth([], $custom . '2024-10-28&end=2024-10-27'), 'nicht vor dem Startdatum')
        && str_contains(requestAuth([], $custom . '2024-02-30&end=2024-10-27'), 'gültiges Start- und Enddatum')
        && str_contains(requestAuth([], $custom . '2024-10-27'), 'gültiges Start- und Enddatum'), 'Leere und ungültige Datumsbereiche');
    $pdo->exec("UPDATE $db.hourly_metrics SET hour_utc='2024-03-31 00:00:00'
        WHERE tenant_id=1 AND device_id=2 AND hour_utc='2024-10-27 01:00:00'");
    $spring = requestAuth([], $custom . '2024-03-31&end=2024-03-31');
    verifyAuth(str_contains($spring, '1.320 min') && !str_contains($spring, '31.03.2024 02:00'), 'Frühlingstag mit 23 Stunden');
    $pdo->exec("UPDATE $db.hourly_metrics SET hour_utc='2024-10-27 01:00:00'
        WHERE tenant_id=1 AND device_id=2 AND hour_utc='2024-03-31 00:00:00'");
    $id = (int) $pdo->query("SELECT import_id FROM $db.import_issues WHERE issue_code='inferred_standard_time'")->fetchColumn();
    $where = "tenant_id=1 AND device_id=2 AND import_id=$id";
    $pdo->exec("UPDATE $db.imports SET parser_version='trend-1',accepted_rows=2,rejected_rows=60 WHERE tenant_id=1 AND device_id=2 AND id=$id");
    $pdo->exec("UPDATE $db.import_issues SET issue_code='local_time' WHERE $where");
    $pdo->exec("UPDATE $db.source_ranges SET first_utc='2024-10-27 02:00:00',line_from=63 WHERE $where AND line_from=3");
    verifyAuth(str_contains(requestAuth($upload), 'Aktualisierte Logs: 1') &&
        str_contains(requestAuth($upload), 'Bereits vorhanden: 1') &&
        (int) $pdo->query("SELECT SUM(line_to-line_from+1) FROM $db.source_ranges WHERE $where")->fetchColumn() === 62,
        'Alten Import einmalig ergänzen');
    $zip->open($batch, ZipArchive::OVERWRITE);
    $zip->addFromString('logs/changed.log', str_replace('03:00 27.10.2024;11;25;', '03:00 27.10.2024;11;28;', foldFixture()));
    $zip->close();
    requestAuth($upload);
    $fallback = requestAuth([], '?view=status');
    verifyAuth(str_contains($fallback, '27.10.2024 02:59 (2)') && !str_contains($fallback, '28,00 °C'),
        'Status überspringt widersprüchliche letzte Minute');
    $pdo->exec("INSERT INTO $db.measurement_series VALUES(1,1,1,'Trendlog','trendlog_raw')");
    $pdo->exec("CREATE TEMPORARY TABLE $db.sample_hour AS SELECT * FROM $db.hourly_metrics
        WHERE tenant_id=1 AND device_id=2 LIMIT 1");
    $pdo->exec("UPDATE $db.sample_hour SET device_id=1");
    $pdo->exec("INSERT INTO $db.hourly_metrics SELECT * FROM $db.sample_hour");
    $multiple = requestAuth([], '?period=day&series=1:2:1');
    verifyAuth(str_contains($multiple, '<select name="series">') && str_contains($multiple, 'value="1:1:1"')
        && str_contains($multiple, 'value="1:2:1" selected'), 'Auswahl bei mehreren sichtbaren Wärmepumpen');
    requestAuth(['action'=>'create_owner','username'=>'private.owner','email'=>'owner@example.org','name'=>'Separate Testanlage','password'=>$password]);
    $ownerCookies = $cookies;
    $ownerCsrf = $csrf;
    $cookies = [];
    requestAuth();
    $key = secretAuth(requestAuth(['action'=>'login','username'=>'private.owner','password'=>$password]));
    $codePage = requestAuth(['action'=>'activate','code'=>$otp->getCurrentOtp($key)]);
    preg_match_all('/[0-9a-f]{24}/', explode('</pre>', explode('<pre>', $codePage)[1])[0], $ownerCodes);
    requestAuth([], '?page=installations');
    $ownPlants = requestAuth(['tenant'=>3,'name'=>'Anlage C'] + $plant);
    preg_match('/<p role="alert"[^>]*>([^<]+)/', $ownPlants, $plantError);
    verifyAuth(str_contains($ownPlants, 'Anlage C') && !str_contains($ownPlants, 'Haus &lt;A&gt;'), 'Anlagenbesitzer verwaltet eigenen Bereich ' . ($plantError[1] ?? ''));
    requestAuth(['destination'=>'3:1','logs'=>new CURLFile($fixture),'action'=>'upload_logs']);
    requestAuth(['mode'=>'copy','new_title'=>'Freigabe C','view_series'=>'3:1:1'] + $edit);
    verifyAuth(str_contains(requestAuth([], '?page=account&tab=views'), 'Freigabe C')
        && str_contains(requestAuth([], '?page=account&tab=guests'), '3:1:1:1'), 'Anlagenbesitzer importiert und erstellt eigene Ansicht');
    $exportFields = ['action'=>'export_installation','export_format'=>'json','tenant'=>3,'installation'=>1,'device'=>1];
    $response = requestAuth($exportFields);
    verifyAuth(str_contains($response, 'attachment; filename="xls-anlage-1.json"'), 'Anlagenexport als Download');
    $document = json_decode(explode("\r\n\r\n", $response, 2)[1], true, 6, JSON_THROW_ON_ERROR);
    $expected = json_decode($pdo->query("SELECT snapshot FROM $db.installation_revisions WHERE tenant_id=3 AND installation_id=1
        ORDER BY revision DESC LIMIT 1")->fetchColumn(), true);
    verifyAuth($document['settings'] == $expected && count($document) === 3 && isset($expected['night_price_1'], $expected['watts_circuit_1']),
        'Anlagenexport enthält nur Einstellungen mit Tarifhistorie und Leistungen');
    $importFields = ['action'=>'import_installation','tenant'=>3];
    $invalid = $document;
    $invalid['settings']['tenant'] = '1';
    verifyAuth(str_contains(requestAuth($importFields + ['installation_file'=>new CURLStringFile(json_encode($invalid), 'test.json')]),
        'Ungültiger Anlagenexport'), 'Anlagenexport mit fremden IDs abgewiesen');
    $invalid = $document;
    $invalid['settings']['watts_circuit_2'] = '-10';
    verifyAuth(str_contains(requestAuth($importFields + ['installation_file'=>new CURLStringFile(json_encode($invalid), 'test.json')]),
        'positive Leistung'), 'Anlagenimport validiert Leistungen');
    $document['settings']['watts_circuit_2'] = '19.5';
    $document['settings']['boundary'] = '=1+1';
    $document['settings']['hydraulics'] = 'Wärme; "A"';
    $document['settings']['circuits'] = "'+Kreis";
    $file = new CURLStringFile(json_encode($document), 'test.json', 'application/json');
    verifyAuth(str_contains(requestAuth(['tenant'=>1,'installation_file'=>$file] + $importFields), 'Keine Berechtigung')
        && str_contains(requestAuth(['tenant'=>1] + $exportFields), 'Keine Berechtigung'), 'Anlagentransfer prüft Eigentümer');
    $copy = requestAuth($importFields + ['installation_file'=>$file]);
    verifyAuth(str_contains($copy, 'als neue Anlage importiert') && str_contains($copy, 'name="watts_circuit_2" value="19.5"')
        && !$pdo->query("SELECT 1 FROM $db.imports WHERE tenant_id=3 AND device_id=2")->fetchColumn(), 'Anlagenimport ohne Messdaten');
    $again = requestAuth(['installation'=>2,'device'=>2] + $exportFields);
    verifyAuth(json_decode(explode("\r\n\r\n", $again, 2)[1], true) == $document, 'Anlagenimport und erneuter Export vollständig');
    $csvFields = ['export_format'=>'csv','installation'=>2,'device'=>2] + $exportFields;
    $csvResponse = requestAuth($csvFields);
    $csv = explode("\r\n\r\n", $csvResponse, 2)[1];
    verifyAuth(str_contains($csvResponse, 'filename="xls-anlage-2.csv"') && str_contains($csvResponse, 'text/csv')
        && str_starts_with($csv, "\xEF\xBB\xBFFeld;Wert\r\n") && str_contains($csv, "boundary;\"'=1+1\"")
        && str_contains($csv, 'hydraulics;"Wärme; ""A"""'), 'Anlagenexport CSV mit UTF-8, Anführungszeichen und Formelschutz');
    $badCsv = new CURLStringFile($csv . "name;Doppelt\r\n", 'test.csv', 'text/csv');
    verifyAuth(str_contains(requestAuth($importFields + ['installation_file'=>$badCsv]), 'Doppeltes Feld'), 'Anlagenimport CSV prüft doppelte Felder');
    $csvFile = new CURLStringFile($csv, 'test.csv', 'text/csv');
    verifyAuth(str_contains(requestAuth($importFields + ['installation_file'=>$csvFile]), 'als neue Anlage importiert'), 'Anlagenimport CSV');
    $again = requestAuth(['installation'=>3,'device'=>3] + $exportFields);
    verifyAuth(json_decode(explode("\r\n\r\n", $again, 2)[1], true) == $document, 'Anlagenimport CSV entspricht JSON einschließlich Tarifhistorie und Leistungen');
    $guestPage = requestAuth(['choice'=>'3:1:1:1'] + $guestData);
    verifyAuth(str_contains($guestPage, 'Gastzugang angelegt') && preg_match('/guest=([0-9a-f]{32})/', $guestPage, $link), 'Anlagenbesitzer erstellt Gastzugang');
    $privateCookies = $cookies;
    $cookies = $ownerCookies;
    $csrf = $ownerCsrf;
    verifyAuth(str_contains(requestAuth(['action'=>'remove_guest','invitation'=>$link[1],'confirm'=>'yes']), 'Gastzugang nicht verfügbar')
        && str_contains(requestAuth(['choice'=>'3:1:1:1'] + $guestData), 'eigene Ansicht auswählen'), 'Plattform-Admin kann fremde Gastzugänge nicht verwalten');
    $prepare = ['action'=>'prepare_deletion','current'=>$password,'code'=>$ownerCodes[0][0]];
    verifyAuth(!str_contains(requestAuth([], '?page=account&tab=deletion'), 'name="prepare_deletion"')
        && str_contains(requestAuth($prepare), 'Keine Berechtigung zur Kontolöschung'), 'Selbstlöschung für Plattform-Admin gesperrt');
    $cookies = [];
    requestAuth([], '?guest=' . $link[1]);
    requestAuth(['invitation'=>$link[1]] + $guestLogin);
    requestAuth($prepare, '', 403);
    $activeGuest = $cookies;
    $cookies = $privateCookies;
    requestAuth([], '?page=account&tab=deletion');
    $deleteAccount = ['action'=>'delete_account','confirm_name'=>'private.owner','confirm'=>'yes','confirm_plants'=>'yes'];
    verifyAuth(str_contains(requestAuth($deleteAccount), 'erneut zur Kontolöschung anmelden')
        && str_contains(requestAuth(['current'=>'invalid'] + $prepare), 'Anmeldung fehlgeschlagen')
        && str_contains(requestAuth(['code'=>''] + $prepare), 'Anmeldung fehlgeschlagen'), 'Selbstlöschung braucht Passwort und frischen Faktor');
    $review = requestAuth($prepare);
    verifyAuth(str_contains($review, 'Anlage C') && str_contains($review, 'Gastzugänge 1')
        && preg_match('/name="nonce" value="([a-f0-9]+)"/', $review, $ticket), 'Selbstlöschung zeigt Umfang vor Bestätigung');
    requestAuth(['action'=>'cancel_deletion']);
    verifyAuth(str_contains(requestAuth(['nonce'=>$ticket[1]] + $deleteAccount), 'erneut zur Kontolöschung anmelden'), 'Selbstlöschung abgebrochen');
    $review = requestAuth(['code'=>$ownerCodes[0][1]] + $prepare);
    verifyAuth(preg_match('/name="nonce" value="([a-f0-9]+)"/', $review, $ticket) === 1, 'Selbstlöschung erneut freigegeben');
    $deleteAccount['nonce'] = $ticket[1];
    verifyAuth(str_contains(requestAuth(['confirm_name'=>'test.admin'] + $deleteAccount), 'exakt eingeben')
        && str_contains(requestAuth(['confirm'=>''] + $deleteAccount), 'exakt eingeben')
        && str_contains(requestAuth(['confirm_plants'=>''] + $deleteAccount), 'zusätzlich bestätigen'), 'Selbstlöschung prüft Benutzername und beide Bestätigungen');
    $pdo->exec("INSERT INTO $db.tenant_memberships(tenant_id,user_id,role_key) VALUES(3,2,'viewer')");
    verifyAuth(str_contains(requestAuth($deleteAccount), 'geteilten') && is_dir($archive . '/3'), 'Selbstlöschung schützt geteilte Bereiche');
    $pdo->exec("DELETE FROM $db.tenant_memberships WHERE tenant_id=3 AND user_id=2");
    $ownerId = (int) $pdo->query("SELECT id FROM $db.users WHERE username='private.owner'")->fetchColumn();
    $validKey = $pdo->query("SELECT archive_key FROM $db.imports WHERE tenant_id=3")->fetchColumn();
    $pdo->exec("UPDATE $db.imports SET archive_key='00000000000000000000000000000000.gz' WHERE tenant_id=3");
    verifyAuth(str_contains(requestAuth($deleteAccount), 'nicht sicher löschbar')
        && is_file($archive . '/3/' . $validKey)
        && $pdo->query("SELECT 1 FROM $db.users WHERE id=$ownerId")->fetchColumn(), 'Selbstlöschung bei fehlender Archivdatei abgebrochen');
    $pdo->prepare("UPDATE $db.imports SET archive_key=? WHERE tenant_id=3")->execute([$validKey]);
    $removed = requestAuth($deleteAccount);
    clearstatcache();
    verifyAuth(str_contains($removed, 'Dein Konto wurde gelöscht') && !is_dir($archive . '/3')
        && !$pdo->query("SELECT 1 FROM $db.users WHERE id=$ownerId")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.tenants WHERE id=3")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.guest_access WHERE tenant_id=3")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.imports WHERE tenant_id=1")->fetchColumn(), 'Selbstlöschung entfernt eigenes Konto, Anlagen, Archiv und Gäste isoliert');
    $cookies = $activeGuest;
    verifyAuth(str_contains(requestAuth(), 'Anmelden'), 'Selbstlöschung beendet aktive Gastanmeldung');
    $cookies = $ownerCookies;
    $csrf = $ownerCsrf;
    $delete = ['action'=>'delete_tenant','tenant'=>'1','confirm_name'=>'Eins','confirm'=>'yes'];
    $tenants = requestAuth([], '?page=settings&tab=tenants');
    verifyAuth(str_contains($tenants, 'Mandant endgültig löschen')
        && str_contains(requestAuth(array_replace($delete, ['confirm_name'=>'Zwei'])), 'exakt eingeben')
        && str_contains(requestAuth(array_diff_key($delete, ['confirm'=>true])), 'exakt eingeben'),
        'Mandantenlöschung erfordert Namen und Bestätigung');
    verifyAuth(str_contains(requestAuth($delete), 'nicht sicher löschbar')
        && $pdo->query("SELECT COUNT(*) FROM $db.hourly_metrics WHERE tenant_id=1")->fetchColumn() > 0,
        'Ungültiger Archivschlüssel verhindert Mandantenlöschung');
    $fileKey = bin2hex(random_bytes(16)) . '.gz';
    file_put_contents($archive . '/1/' . $fileKey, gzencode('test'));
    $pdo->exec("UPDATE $db.imports SET archive_key='$fileKey' WHERE tenant_id=1 AND archive_key='example'");
    $removePlant = ['action'=>'delete_installation','tenant'=>1,'installation'=>2,'revision'=>2,'confirm_name'=>'Haus B','confirm'=>'yes'];
    verifyAuth(str_contains(requestAuth([], '?page=installations'), 'Anlage endgültig löschen')
        && str_contains(requestAuth(array_replace($removePlant, ['confirm_name'=>'Haus A'])), 'exakt eingeben')
        && str_contains(requestAuth(array_diff_key($removePlant, ['confirm'=>true])), 'exakt eingeben')
        && str_contains(requestAuth(array_replace($removePlant, ['revision'=>1])), 'inzwischen geändert'),
        'Anlagenlöschung prüft Name, Bestätigung und Revision');
    $pdo->exec("INSERT INTO $db.dashboards VALUES(1,905,1,'Löschtest',1,JSON_OBJECT());
        INSERT INTO $db.dashboard_widgets VALUES(1,905,1,2,1,'energy',1,3,JSON_OBJECT());
        INSERT INTO $db.publications VALUES(1,905,905,'test-delete',JSON_OBJECT(),NOW(),NULL)");
    verifyAuth(str_contains(requestAuth($removePlant), 'Anlage und ihre Messdaten wurden gelöscht'),
        'Anlage gelöscht');
    clearstatcache();
    verifyAuth(!$pdo->query("SELECT 1 FROM $db.devices WHERE tenant_id=1 AND id=2")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.imports WHERE tenant_id=1 AND device_id=2")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.hourly_metrics WHERE tenant_id=1 AND device_id=2")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.dashboards WHERE tenant_id=1 AND id=905")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.publications WHERE tenant_id=1 AND id=905")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.hourly_metrics WHERE tenant_id=1 AND device_id=1")->fetchColumn()
        && is_file($archive . '/1/' . $fileKey) && count(glob($archive . '/1/*.gz')) === 1,
        'Anlage mit Messdaten, Ansichten und Archiv entfernt, andere Anlage erhalten');
    $replacement = requestAuth(array_replace($plant, ['name'=>'Ersatz']));
    verifyAuth(!str_contains($replacement, 'destination=1:2') && !str_contains($replacement, 'id="plant-1-2"')
        && str_contains($replacement, 'Ersatz') && str_contains(requestAuth($removePlant), 'nicht gefunden'),
        'Gelöschte Anlagen- und Gerätekennungen bleiben gesperrt');
    $deleted = requestAuth($delete);
    clearstatcache();
    preg_match('/<p role="(?:alert|status)"[^>]*>([^<]+)/', $deleted, $notice);
    verifyAuth(str_contains($deleted, 'Mandant wurde gelöscht'), 'Mandantenlöschung mit Rückmeldung · ' . ($notice[1] ?? 'fehlt'));
    verifyAuth(!is_dir($archive . '/1'), 'Mandantenarchiv entfernt, verbleibende Dateien ' . count(glob($archive . '/1/*')));
    verifyAuth(!$pdo->query("SELECT 1 FROM $db.tenants WHERE id=1")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM $db.hourly_metrics WHERE tenant_id=1")->fetchColumn(), 'Mandant und Stundenwerte entfernt');
    verifyAuth($pdo->query("SELECT 1 FROM $db.imports WHERE tenant_id=2")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.tenant_memberships WHERE tenant_id=2 AND user_id=1")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.users WHERE id=2")->fetchColumn()
        && $pdo->query("SELECT 1 FROM $db.security_events WHERE tenant_id=1 AND action_key='delete_tenant'")->fetchColumn(),
        'Mandant samt Messdaten und Archiv gelöscht, andere Mandanten und Benutzer erhalten');
    verifyAuth(str_contains(requestAuth($delete), 'existiert nicht mehr'), 'Erneute Mandantenlöschung abgewiesen');
    $cli = proc_open([PHP_BINARY,'scripts/auth.php','recover','test.admin'], [1=>['pipe','w']], $out, dirname(__DIR__), $env + getenv());
    $result = stream_get_contents($out[1]);
    fclose($out[1]);
    verifyAuth(proc_close($cli) === 0 && str_contains($result, 'Neues Passwort')
        && $pdo->query("SELECT totp_ciphertext IS NULL FROM $db.users WHERE id=1")->fetchColumn(), 'CLI-Recovery');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if (isset($configFile)) {
        if (is_file($errorLog)) {
            foreach (file($errorLog) as $line) {
                if (str_contains($line, 'AH00035') || str_contains($line, 'AH00526')) {
                    echo $line;
                }
            }
        }
        foreach ([$configFile, $errorLog, $pidFile] as $temporary) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
    $pdo->exec("DROP DATABASE $db");
    if (is_file($dir . '/batch.zip')) {
        unlink($dir . '/batch.zip');
    }
    if (is_file($dir . '/oszisettings.csv')) {
        unlink($dir . '/oszisettings.csv');
    }
    if (is_dir($archive)) {
        foreach ([1,3] as $tenantNumber) {
            $testDir = $archive . '/' . $tenantNumber;
            foreach (glob($testDir . '/*.gz') as $file) {
                unlink($file);
            }
            if (is_dir($testDir)) {
                rmdir($testDir);
            }
        }
        rmdir($archive);
    }
    foreach (glob($dir . '/sess_*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
