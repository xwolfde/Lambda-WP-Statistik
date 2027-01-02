<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use DomainException;
use PDO;

final class Authentication {
    private Sessions $sessions;
    private Factors $factors;
    private Installer $installer;
    private bool $loginAttempt = false;
    private array $buckets = [];
    private array $codes = [];
    private const FAILURE = 'Anmeldung fehlgeschlagen. Bitte Eingaben prüfen oder später erneut versuchen.';

    public function __construct(private Accounts $accounts, private Config $config, private LoginLimit $limit) {
        $trusted = Factors::trusted($_SERVER['REMOTE_ADDR'], $config->networks);
        $this->sessions = new Sessions($accounts, $trusted);
        $this->factors = new Factors($accounts, $config);
        $this->installer = new Installer($accounts);
    }

    public function run(): void {
        $a = $this->accounts;
        $db = $a->db;
        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        $page = $_GET['page'] ?? '';
        $guests = new GuestAccess($a);
        $guest = null;
        if (isset($_SESSION['guest'])) {
            $guest = $guests->current($_SESSION['guest']);
            if (!$guest) {
                $this->sessions->clear();
                header('Location: ./', true, 303);
                return;
            }
            if ($post) {
                if (($_POST['action'] ?? '') === 'logout' && HttpGuard::csrf($_POST['csrf'] ?? null)) {
                    $this->sessions->clear();
                    header('Location: ./', true, 303);
                } else {
                    http_response_code(403);
                }
                return;
            }
            if (($page !== '' && !SitePages::requested()) || ($_GET['series'] ?? $guest['series']) !== $guest['series']
                || ($_GET['view'] ?? $guest['view']) !== $guest['view'] || isset($_GET['curves']) || isset($_GET['sensor'])) {
                http_response_code(403);
                return;
            }
        }
        $upload = $post && ($_POST['action'] ?? '') === 'upload_logs';
        $importAction = $upload || ($post && in_array($_POST['action'] ?? '', ['apply_suggestions','upload_oszi','save_oszi'], true));
        $deletingPlant = $post && ($_POST['action'] ?? '') === 'delete_installation';
        $diagramAction = $post && in_array($_POST['action'] ?? '', ['upload_diagram','reset_diagram'], true);
        $transfer = $post && in_array($_POST['action'] ?? '', ['import_installation','export_installation'], true);
        $savingPlant = $transfer || $diagramAction || $post && ($_POST['action'] ?? '') === 'save_installation';
        $savingView = $post && ($_POST['action'] ?? '') === 'save_view';
        $actionTab = $post ? SettingsTabs::forAction($_POST) : null;
        $requestedTab = $_GET['tab'] ?? 'general';
        $accountTab = AccountTabs::selected($requestedTab, $_POST['action'] ?? null);
        $tab = $actionTab ?? (is_string($requestedTab) && isset(SettingsTabs::LABELS[$requestedTab]) ? $requestedTab : 'general');
        $error = '';
        $user = null;
        $installed = $this->installer->installed();
        if (($_SESSION['pending']['expires'] ?? 0) < time()) {
            unset($_SESSION['pending']);
        }
        try {
            if ($post) {
                Accounts::check(HttpGuard::csrf($_POST['csrf'] ?? null), 'Formular abgelaufen. Bitte erneut versuchen.');
                $this->validateFields();
                if (!$upload) {
                    Accounts::check($a->query("SELECT GET_LOCK(SHA2(CONCAT(DATABASE(),'auth'),256),5)")->fetchColumn());
                }
                if ($installed && $this->limit->blocked()) {
                    return;
                }
                if (!$installed && $_POST['action'] === 'install') {
                    Accounts::check(strlen($this->config->installToken) >= 32
                        && hash_equals($this->config->installToken, $_POST['install_token'] ?? ''), 'Installationsschlüssel ungültig.');
                    $this->installer->prepare();
                    $installed = true;
                }
            }
            $db->beginTransaction();
            $user = $installed && !$guest ? $this->sessions->current() : null;
            if (!empty($user['system_admin'])) {
                // Older installations could grant platform rights to more than one account.
                $user['system_admin'] = (int) $a->query('SELECT MIN(id) FROM users WHERE system_admin AND enabled')->fetchColumn() === $user['id'];
            }
            $ownerView = $savingView && empty($user['system_admin']) && $user && $a->ownsPlants($user['id']);
            if ($ownerView) {
                $actionTab = null;
            }
            if (($page === 'settings' || $actionTab !== null) && empty($user['system_admin'])) {
                $db->commit();
                http_response_code(403);
                echo 'Diese Aktion ist nicht möglich. Die Einstellungen sind dem Plattform-Admin vorbehalten.';
                return;
            }
            if ($post && in_array($_POST['action'], ['add_guest','remove_guest','invite_guest'], true)) {
                Accounts::check($user && empty($_SESSION['pending']) && $a->ownsPlants($user['id']));
                if ($_POST['action'] === 'add_guest') {
                    $guests->create($user['id'], $_POST);
                } else {
                    $guests->manage($user['id'], $_POST, $this->config->publicUrl);
                }
                $_SESSION['guest_notice'] = match ($_POST['action']) {
                    'add_guest'=>'Gastzugang angelegt.',
                    'remove_guest'=>'Gastzugang widerrufen.',
                    default=>'Einladung an den Mailserver übergeben.',
                };
            } elseif ($importAction) {
                Accounts::check($user && empty($_SESSION['pending']), 'Bitte erneut anmelden.');
                $service = new TrendImports($a, $user['id'], $this->config);
                $selected = $_POST['destination'] ?? '';
                $target = $service->targets()[$selected] ?? null;
                Accounts::check($target, 'Keine Importberechtigung für dieses Gerät.');
                $companion = null;
                if ($upload) {
                    $db->commit();
                    $report = $service->upload($target['tenant'], $target['device'], $_FILES['logs'] ?? [], $companion);
                } elseif ($_POST['action'] === 'upload_oszi') {
                    Accounts::check($target['admin'], 'Nur Anlagenbesitzer können Kurvendateien direkt hochladen.');
                    unset($_SESSION['oszi']);
                    $companion = ['slots'=>OsziSettings::upload($_FILES['oszi'] ?? [])];
                    $report = 'oszisettings.csv gelesen. Bitte die Kurvenauswahl prüfen.';
                } elseif ($_POST['action'] === 'save_oszi') {
                    $curveUpload = $_SESSION['oszi'] ?? [];
                    Accounts::check($target['admin'] && ($curveUpload['actor'] ?? null) === $user['id']
                        && $curveUpload['target'] === $selected && hash_equals($curveUpload['token'], $_POST['preview'] ?? ''),
                        'Keine gültige Vorschau für diese Wärmepumpe.');
                    $oszi = new OsziSettings($a, $user['id']);
                    $preview = $oszi->preview($target, $curveUpload['slots']);
                    Accounts::check(($curveUpload['matches'] ?? null) === $preview['curves'],
                        'Die Zuordnung hat sich geändert. Bitte die Vorschau erneut prüfen.');
                    $savedCurveView = $oszi->save($preview, $_POST);
                    $report = 'Persönliche Kurvenansicht angelegt.';
                } else {
                    $service->apply($target, $_POST);
                    $report = 'Ausgewählte Angaben übernommen.';
                }
            } elseif ($deletingPlant || ($post && $_POST['action'] === 'delete_tenant')) {
                Accounts::check($user && empty($_SESSION['pending']), 'Bitte erneut anmelden.');
                $deletion = $deletingPlant ? new InstallationDeletion($a, $this->config) : new TenantDeletion($a, $this->config);
                $archiveCleanup = $deletion->remove($user, $_POST);
            } elseif ($savingView) {
                Accounts::check($user && empty($_SESSION['pending']), 'Bitte erneut anmelden.');
                $savedView = (new DashboardViews($a, $user['id']))->save($_POST);
            } elseif ($post && in_array($_POST['action'], ['prepare_deletion','cancel_deletion','delete_account'], true)) {
                Accounts::check($user && empty($_SESSION['pending']) && !$user['system_admin'], 'Keine Berechtigung zur Kontolöschung.');
                $deletion = new AccountDeletion($a, $this->config);
                if ($_POST['action'] === 'cancel_deletion') {
                    unset($_SESSION['deletion']);
                } elseif ($_POST['action'] === 'prepare_deletion') {
                    unset($_SESSION['deletion']);
                    $scope = $deletion->scope($user);
                    $this->loginAttempt = true;
                    $this->throttle($user['username']);
                    Accounts::check(password_verify($_POST['current'] ?? '', $user['password_hash'])
                        && $this->factors->verify($user, trim($_POST['code'] ?? '')), self::FAILURE);
                    $this->success();
                    $approval = ['id'=>$user['id'], 'sid'=>$user['sid'], 'scope'=>$scope,
                        'expires'=>time() + 300, 'nonce'=>bin2hex(random_bytes(32))];
                } else {
                    $approval = $_SESSION['deletion'] ?? null;
                    Accounts::check(AccountDeletion::valid($approval, $user)
                        && hash_equals($approval['nonce'], $_POST['nonce'] ?? ''), 'Bitte erneut zur Kontolöschung anmelden.');
                    $archives = $deletion->remove($user, $approval['scope'], $_POST);
                }
            } elseif ($transfer) {
                Accounts::check($user && empty($_SESSION['pending']), 'Bitte erneut anmelden.');
                $handler = new InstallationTransfer(new Installations($a, $user['id']));
                if ($_POST['action'] === 'export_installation') {
                    $format = $_POST['export_format'] ?? 'csv';
                    $download = $handler->export($_POST['tenant'], $_POST['installation'], $_POST['device'], $format);
                } else {
                    $savedId = $handler->import($_POST['tenant'], $_FILES['installation_file'] ?? null);
                }
            } elseif ($savingPlant) {
                Accounts::check($user && empty($_SESSION['pending']), 'Bitte erneut anmelden.');
                $savedId = $diagramAction
                    ? (new PlantDiagram($a))->save($user['id'], $_POST, $_FILES['diagram'] ?? null)
                    : (new Installations($a, $user['id']))->save($_POST);
            } elseif ($post) {
                $this->dispatch($user, $installed);
            }
            if ($db->inTransaction()) {
                $db->commit();
            }
        } catch (DomainException | \PDOException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($exception instanceof \PDOException && ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $error = $exception instanceof DomainException ? $exception->getMessage() : 'Benutzername bereits vergeben.';
            if ($this->loginAttempt) {
                $this->limit->failed();
                if ($this->limit->blocked()) {
                    return;
                }
            }
            if ($this->buckets) {
                foreach ($this->buckets as $key) {
                    $a->query('INSERT INTO login_attempts(bucket,failures) VALUES(?,1)
                        ON DUPLICATE KEY UPDATE failures=IF(attempted<NOW()-INTERVAL 15 MINUTE,1,failures+1), attempted=NOW()', $key);
                }
                $a->event('failure', $user['id'] ?? null);
            }
            $installed = $this->installer->installed();
        } finally {
            if ($post && !$upload) {
                $a->query("SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(),'auth'),256))");
            }
        }
        if (!$post && $page === 'installations' && isset($_GET['diagram'])) {
            if (!$user || !empty($_SESSION['pending'])) {
                http_response_code(403);
                return;
            }
            (new PlantDiagram($a))->serve($user['id'], $_GET['diagram']);
            return;
        }
        $newAdmin = $post && !$error && $_POST['action'] === 'install' && $this->codes;
        $adminHome = $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($user['system_admin']);
        if ($newAdmin || $adminHome) {
            try {
                $this->installer->ensureSiteSchema();
                (new SitePages($a))->initialize();
            } catch (\Throwable $failure) {
                // Keep the one-time recovery codes visible even when DDL fails.
                error_log('Lambda: WP-Schema konnte nicht ergänzt werden. Fehlercode ' . $failure->getCode());
                $error = 'Einrichtung unvollständig. Bitte docs/schema.sql und Datenbankrechte prüfen. '
                    . 'Der nächste Aufruf als Systemadmin wiederholt die Einrichtung.';
            }
        }
        if ($post && !$error && !$this->codes) {
            if ($_POST['action'] === 'prepare_deletion') {
                $_SESSION['deletion'] = $approval;
            } elseif ($_POST['action'] === 'delete_account') {
                $this->sessions->clear();
                $complete = true;
                foreach ($archives as $archive) {
                    if (!$archive->clearArchive()) {
                        $complete = false;
                    }
                }
                $_SESSION['deletion_notice'] = $complete ? 'Dein Konto wurde gelöscht. Alle Sitzungen wurden beendet.'
                    : 'Dein Konto wurde gelöscht. Nicht alle Archivdateien konnten entfernt werden. Bitte informiere den Plattform-Admin.';
                header('Location: ./', true, 303);
                return;
            }
            if ($savingView) {
                $_SESSION['view_saved'] = true;
                $params = ['page'=>$ownerView ? 'account' : 'settings','tab'=>'views','view'=>$savedView, 'series'=>$_POST['view_series']];
                header('Location: ./?' . http_build_query($params), true, 303);
                return;
            }
            if ($importAction) {
                if ($companion !== null) {
                    unset($_SESSION['oszi']);
                    if (isset($companion['slots'])) {
                        $_SESSION['oszi'] = ['actor'=>$user['id'],'target'=>$selected,'slots'=>$companion['slots'],
                            'token'=>bin2hex(random_bytes(16))];
                    }
                }
                if (isset($savedCurveView)) {
                    unset($_SESSION['oszi']);
                    $_SESSION['curve_link'] = ['series'=>$preview['series'],'view'=>$savedCurveView];
                }
                $_SESSION['import_result'] = [$selected, $report];
                header('Location: ./?page=installations&tab=imports&destination=' . rawurlencode($selected), true, 303);
                return;
            }
            if (isset($download)) {
                header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'application/json') . '; charset=utf-8');
                header('Content-Disposition: attachment; filename="xls-anlage-' . (int) $_POST['installation'] . '.' . $format . '"');
                header('Cache-Control: private, no-store');
                header('X-Content-Type-Options: nosniff');
                echo $download;
                return;
            }
            if ($savingPlant) {
                $_SESSION['plant_saved'] = $transfer ? 'import' : true;
                header('Location: ./?page=installations#plant-' . (int) $_POST['tenant'] . '-' . $savedId, true, 303);
                return;
            }
            if (in_array($_POST['action'], ['save_settings','save_website'], true)) {
                $_SESSION['settings_saved'] = true;
                header('Location: ./?page=settings&tab=' . $actionTab, true, 303);
                return;
            }
            if ($_POST['action'] === 'save_page') {
                header('Location: ./?page=' . $_POST['slug'], true, 303);
                return;
            }
            if ($deletingPlant) {
                $_SESSION['plant_deleted'] = $archiveCleanup->clearArchive()
                    ? 'Die Anlage und ihre Messdaten wurden gelöscht.'
                    : 'Die Anlage wurde gelöscht. Bitte das Archiv für Mandant ' . (int) $_POST['tenant']
                        . ' prüfen. Nicht alle zugehörigen Dateien konnten entfernt werden.';
                header('Location: ./?page=installations', true, 303);
                return;
            }
            if (isset($archiveCleanup)) {
                $_SESSION['tenant_deleted'] = $archiveCleanup->clearArchive()
                    ? 'Der Mandant wurde gelöscht.'
                    : 'Der Mandant wurde gelöscht. Das Archiv für Mandant ' . (int) $_POST['tenant']
                        . ' konnte nicht vollständig entfernt werden. Bitte das Archivverzeichnis prüfen.';
            }
            if ($actionTab !== null) {
                header('Location: ./?page=settings&tab=' . $actionTab, true, 303);
                return;
            }
            $stay = $user && !in_array($_POST['action'], ['logout', 'all'], true);
            header('Location: ' . ($stay ? './?page=account&tab=' . $accountTab : './'), true, 303);
            return;
        }
        $pending = $_SESSION['pending'] ?? null;
        $signedIn = ($user || $guest) && !$pending && !$this->codes;
        $canManageViews = $signedIn && $user && $a->ownsPlants($user['id']);
        $accountTabs = AccountTabs::LABELS;
        if (!$canManageViews || $user['system_admin']) {
            unset($accountTabs['views'], $accountTabs['deletion']);
        }
        if (!$canManageViews) {
            unset($accountTabs['guests']);
        }
        if (!isset($accountTabs[$accountTab])) {
            $accountTab = 'profile';
        }
        $readerId = $guest['owner'] ?? $user['id'] ?? null;
        $profileTime = $signedIn ? new ProfileTime($a, $readerId) : null;
        $slug = $post ? null : SitePages::requested();
        $settings = $installed ? (new SiteSettings($a))->read() : [];
        $siteTitle = $settings['title'] ?? $this->config->title;
        $logoUrl = !empty($settings['custom_logo']) ? './?asset=logo&v=' . $settings['revision'] : SiteSettings::LOGO;
        $editing = $signedIn && !$guest && $user['system_admin'] && ($post ? $actionTab !== null : $page === 'settings');
        $imports = $signedIn && ($post ? $importAction : $page === 'imports'
            || ($page === 'installations' && $requestedTab === 'imports'));
        $plants = $imports || ($signedIn && ($post ? ($savingPlant || $deletingPlant) : $page === 'installations'));
        if ($plants) {
            $registry = new Installations($a, $user['id']);
            $memberships = $registry->memberships();
            $roles = array_column($memberships, 'role_key');
            $plantTabs = ['mine'=>'Meine Anlagen'];
            if (array_intersect(['admin','editor'], $roles)) {
                $plantTabs['imports'] = 'Datenimport';
            }
            if (in_array('admin', $roles, true)) {
                $plantTabs['new'] = 'Neue Anlage';
            }
            $plantTabs['history'] = 'Änderungshistorie';
            $plantTab = $post ? (($_POST['installation'] ?? '') === '0' || $_POST['action'] === 'import_installation' ? 'new' : 'mine') : $requestedTab;
            if (!is_string($plantTab) || !isset($plantTabs[$plantTab])) {
                $plantTab = 'mine';
            }
            if ($imports) {
                $plantTab = 'imports';
            }
        }
        if ($imports) {
            $service = new TrendImports($a, $user['id'], $this->config);
            $targets = $service->targets();
            $curveUpload = $_SESSION['oszi'] ?? [];
            [$selected, $report] = $_SESSION['import_result'] ?? [$_POST['destination'] ?? $_GET['destination'] ?? $curveUpload['target'] ?? '', ''];
            if (!is_string($selected) || !isset($targets[$selected])) {
                $selected = '';
            }
            $curveLink = $_SESSION['curve_link'] ?? null;
            unset($_SESSION['curve_link'], $preview);
            if (($curveUpload['actor'] ?? null) === $user['id'] && $curveUpload['target'] === $selected && isset($targets[$selected])) {
                $oszi = new OsziSettings($a, $user['id']);
                $preview = $oszi->preview($targets[$selected], $curveUpload['slots']);
                $coverage = $oszi->coverage($preview, $service);
                if (($curveUpload['matches'] ?? null) !== $preview['curves']) {
                    $curveUpload['token'] = $_SESSION['oszi']['token'] = bin2hex(random_bytes(16));
                }
                $_SESSION['oszi']['matches'] = $preview['curves'];
            }
            unset($_SESSION['import_result']);
        }
        $account = $signedIn && !$guest && !$editing && !$plants && ($page === 'account' || $post);
        $dashboard = $signedIn && !$account && !$slug && !$editing && !$plants;
        if ($plants && !$imports) {
            try {
                $inventory = $registry->overview();
            } catch (\PDOException $failure) {
                if (($failure->errorInfo[1] ?? 0) !== 1146) {
                    throw $failure;
                }
                $error = 'Die Anlagentabellen fehlen. Bitte die Startseite als Systemadmin aufrufen.';
            }
        }
        $pages = $installed && ($slug || ($editing && $tab === 'pages')) ? (new SitePages($a))->all() : [];
        $hasData = null;
        $overview = [];
        if (($editing && $tab === 'views') || ($account && $accountTab === 'views')) {
            $canManageViews = true;
            $devices = (new Dashboard($a, $user['id'], $profileTime, $settings))->devices(true);
            $selected = $_POST['view_series'] ?? $_GET['series'] ?? null;
            if (!is_string($selected) || !isset($devices[$selected])) {
                $selected = array_key_first($devices);
            }
            if ($selected !== null) {
                $views = (new DashboardViews($a, $user['id']))->read($devices[$selected]);
                $requested = $_POST['view'] ?? $_GET['view'] ?? 'standard';
                $viewKey = is_string($requested) && isset($views[$requested]) ? $requested : 'standard';
                $view = $views[$viewKey];
            }
        }
        if ($dashboard && (!$error || $savingView)) {
            try {
                $hasData = (bool) $a->query("SELECT 1 FROM tenant_memberships m
                    JOIN imports i ON i.tenant_id=m.tenant_id
                    WHERE m.user_id=? AND m.active AND i.state='complete' AND i.accepted_rows>0 LIMIT 1",
                    $readerId)->fetchColumn();
                if ($hasData) {
                    $reader = new Dashboard($a, $readerId, $profileTime, $settings);
                    $overview = $reader->read($guest ? ['series'=>$guest['series']] + $_GET : $_GET);
                    if ($overview) {
                        $views = (new DashboardViews($a, $readerId))->read($overview['device']);
                        if ($guest) {
                            if (!isset($views[$guest['view']]) || $views[$guest['view']]['system']) {
                                http_response_code(403);
                                return;
                            }
                            $views = [$guest['view']=>$views[$guest['view']]];
                            $overview['devices'] = [$guest['series']=>$overview['device']];
                        }
                        $requested = $guest['view'] ?? $_GET['view'] ?? 'standard';
                        $viewKey = is_string($requested) && isset($views[$requested]) ? $requested : 'standard';
                        $view = $views[$viewKey];
                        $ranges = [];
                        foreach (is_array($_GET['range'] ?? null) ? $_GET['range'] : [] as $type => $choice) {
                            if (in_array($type, ['annual','monthly'], true) && is_string($choice)
                                && preg_match('/^year:(\d{4})$/D', $choice, $match) && in_array((int) $match[1], $overview['years'], true)) {
                                $ranges[$type] = $choice;
                            }
                            if (is_string($type) && DashboardViews::hasRange($type)
                                && is_string($choice) && Dashboard::validRange($choice) && $choice !== 'inherit') {
                                $ranges[$type] = $choice;
                            }
                        }
                        $widgetData = $reader->widgetData($overview, $view['layout'], array_diff_key($ranges, ['annual'=>true,'monthly'=>true]));
                        $widgetContext = ['guestMode'=>(bool) $guest,'imports'=>new TrendImports($a, $readerId, $this->config)];
                        $widgetContext += Widgets\Uptime::prepare($a, $readerId, $this->config, $profileTime, $overview, $view, $_GET, $widgetData);
                        $widgetContext += Widgets\Temperatures::prepare($a, $readerId, $this->config, $profileTime, $overview, $view, $_GET, $widgetData);
                        $widgetContext += Widgets\Heatmap::prepare($a, $readerId, $this->config, $profileTime, $overview, $view, $_GET, $widgetData);
                        $widgetContext += Widgets\EnergyChart::prepare($a, $readerId, $this->config, $profileTime, $overview, $view, $_GET, $widgetData);
                        $widgetContext += Widgets\Status::prepare($a, $readerId, $this->config, $profileTime, $overview, $view, $_GET, $widgetData);
                        $widgetContext += Widgets\Diagnostics::prepare($widgetContext['imports'], $overview, $view['layout'], $widgetData);
                        $widgetContext['scopMax'] = (int) $settings['scop_max'];
                        $widgetContext['cardTotals'] = Widgets\Scop::totals($widgetContext['imports'], $overview,
                            $view['layout'], $profileTime->zone, $widgetContext['tariff']);
                        $widgetContext += Widgets\Report::prepare($widgetContext['imports'],
                            $overview, $view['layout'], $profileTime->zone, $widgetContext['tariff'], $ranges);
                    }
                }
            } catch (DomainException $failure) {
                $hasData = null;
                $error = $failure->getMessage();
            } catch (\PDOException $failure) {
                $hasData = null;
                if (($failure->errorInfo[1] ?? 0) !== 1146) {
                    throw $failure;
                }
            }
        }
        $secret = $pending ? $this->factors->open($pending['box']) : '';
        $config = $this->config;
        require Config::TEMPLATE_DIR . '/accounts.php';
    }

    private function validateFields(): void {
        $required = match ($_POST['action'] ?? '') {
            'save_website' => ['title', 'revision'],
            'save_settings' => ['revision'],
            'save_page' => ['slug', 'content', 'revision'],
            'profile' => ['email', 'timezone', 'display_name'],
            'install' => ['email', 'name'],
            'tenant' => ['name'],
            'export_installation' => ['tenant','installation','device'],
            'import_installation' => ['tenant'],
            'upload_diagram', 'reset_diagram' => ['tenant','installation','diagram_token'],
            'delete_installation' => ['tenant', 'installation', 'revision', 'confirm_name'],
            'delete_tenant' => ['tenant', 'confirm_name'],
            'create_owner' => ['name','username','email','password'],
            'remove_legacy' => ['tenant','target'],
            'create' => ['username', 'email', 'password'],
            'reset' => ['password'],
            default => ['action'],
        };
        Accounts::check(!array_diff($required, array_keys($_POST)), 'Unvollständiges Formular.');
        foreach (['tenant','target'] as $field) {
            if (isset($_POST[$field])) {
                Accounts::check(ctype_digit($_POST[$field]));
            }
        }
    }

    private function throttle(string $name): void {
        $keys = [hash('sha256', 'ip:' . $_SERVER['REMOTE_ADDR'], true), hash('sha256', 'user:' . strtolower($name), true)];
        $blocked = $this->accounts->query('SELECT 1 FROM login_attempts WHERE bucket IN (?,?)
            AND TIMESTAMPDIFF(SECOND,attempted,NOW()) < IF(failures<3,0,POW(2,LEAST(failures-3,6)))', ...$keys);
        Accounts::check(!$blocked->fetchColumn(), self::FAILURE);
        $this->buckets = $keys;
    }

    private function success(bool $complete = true): void {
        if ($complete && $this->loginAttempt) {
            $this->limit->reset();
        }
        $this->loginAttempt = false;
        if ($this->buckets) {
            $this->accounts->query('DELETE FROM login_attempts WHERE bucket=?', $this->buckets[1]);
            $this->buckets = [];
        }
    }

    private function pending(int $id, string $name, string $hash, string $mode): void {
        Sessions::rotate();
        $_SESSION['pending'] = ['id' => $id, 'name' => $name, 'hash' => $hash, 'mode' => $mode,
            'box' => $this->factors->begin(), 'expires' => time() + 600, 'remember' => isset($_POST['remember'])];
    }

    private function dispatch(?array $user, bool $installed): void {
        $a = $this->accounts;
        $action = $_POST['action'] ?? '';
        $name = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $code = trim($_POST['code'] ?? '');
        $pending = $_SESSION['pending'] ?? null;
        if ($action === 'cancel') {
            unset($_SESSION['pending']);
            return;
        }
        if (!$installed) {
            Accounts::check($action === 'setup' && strlen($this->config->installToken) >= 32
                && hash_equals($this->config->installToken, $_POST['install_token'] ?? ''), 'Installationsschlüssel ungültig.');
            $this->pending(0, $name, '', 'install');
            return;
        }
        if ($action === 'install') {
            Accounts::check(!$this->installer->installed() && ($pending['mode'] ?? '') === 'install');
            $id = $a->create($pending['name'], trim($_POST['email']), $password, true);
            $display = trim($_POST['display_name'] ?? '');
            Accounts::check(mb_strlen($display) <= 120, 'Name zu lang.');
            $a->query('UPDATE users SET display_name=? WHERE id=?', $display, $id);
            $tenant = $a->tenant(trim($_POST['name']), $id);
            $a->event('install', $id, $id, $tenant);
            $this->codes = $this->factors->activate($id, $pending['box'], $code);
            (new SitePages($a))->initialize();
            $this->sessions->issue($id, false);
            return;
        }
        if ($action === 'activate' && $pending) {
            $id = $pending['id'];
            $row = $a->query('SELECT * FROM users WHERE id=? AND enabled FOR UPDATE', $id)->fetch();
            Accounts::check($row && hash_equals($pending['hash'], $row['password_hash'])
                && ($pending['mode'] === 'change' ? ($user['id'] ?? null) === $id : !$row['totp_ciphertext']));
            $this->loginAttempt = $pending['mode'] === 'first';
            $this->throttle($row['username']);
            $this->codes = $this->factors->activate($id, $pending['box'], $code);
            $this->success();
            $this->sessions->issue($id, false, $pending['remember'] ? time() + 2592000 : 0);
            return;
        }
        if (!$user && $action === 'guest_login' && !$pending) {
            $this->loginAttempt = true;
            $email = trim($_POST['email'] ?? '');
            $this->throttle('guest:' . $email);
            $grant = (new GuestAccess($a))->lookup($_POST['invitation'] ?? '');
            $valid = password_verify($password, $grant['password_hash'] ?? self::DUMMY);
            Accounts::check($valid && $grant && strcasecmp($grant['email'], $email) === 0, self::FAILURE);
            $this->success();
            $this->sessions->clear();
            $_SESSION['guest'] = ['key'=>$grant['invitation'],'generation'=>$grant['generation'],'started'=>time(),'touched'=>time()];
            $a->event('guest_login', null, null, $grant['tenant_id']);
            return;
        }
        if (!$user) {
            Accounts::check($action === 'login', 'Bitte erneut anmelden.');
            $this->loginAttempt = true;
            $this->throttle($name);
            $row = $a->query('SELECT * FROM users WHERE username=? FOR UPDATE', $name)->fetch();
            $valid = password_verify($password, $row['password_hash'] ?? self::DUMMY);
            Accounts::check($valid && $row && $row['enabled'] && strcasecmp($row['username'], $name) === 0, self::FAILURE);
            if (!$row['totp_ciphertext']) {
                $this->success(false);
                $this->pending($row['id'], $row['username'], $row['password_hash'], 'first');
                return;
            }
            Accounts::check($this->sessions->trusted || $this->factors->verify($row, $code), self::FAILURE);
            $this->success();
            $this->sessions->issue($row['id'], $this->sessions->trusted, isset($_POST['remember']) ? time() + 2592000 : 0);
            $this->cleanup();
            return;
        }
        $id = $user['id'];
        switch ($action) {
            case 'save_website':
            case 'save_settings':
                (new SiteSettings($a))->save($user, $_POST, $_FILES['logo'] ?? null);
                break;
            case 'save_page':
                (new SitePages($a))->save($user, $_POST['slug'], $_POST['content'], $_POST['revision']);
                break;
            case 'logout':
            case 'all':
            case 'revoke':
                if ($action === 'revoke') {
                    Accounts::check(ctype_digit($_POST['sid'] ?? ''), 'Ungültige Sitzung.');
                }
                $sid = $action === 'revoke' ? (int) $_POST['sid'] : $user['sid'];
                $a->query('DELETE FROM user_sessions WHERE user_id=? AND (id=? OR ?=1)', $id, $sid, (int) ($action === 'all'));
                if ($sid === $user['sid']) {
                    $this->sessions->clear();
                }
                $a->event($action, $id);
                break;
            case 'password':
            case 'factor':
                $this->throttle($user['username']);
                Accounts::check(password_verify($_POST['current'] ?? '', $user['password_hash'])
                    && $this->factors->verify($user, $code), self::FAILURE);
                $this->success();
                if ($action === 'factor') {
                    $this->pending($id, $user['username'], $user['password_hash'], 'change');
                } else {
                    $a->reset($id, $password, false);
                    $this->sessions->issue($id, false);
                    $a->event('password', $id);
                }
                break;
            case 'profile':
                Accounts::check(in_array($_POST['timezone'], timezone_identifiers_list(), true), 'Zeitzone ungültig.');
                $display = trim($_POST['display_name']);
                Accounts::check(mb_strlen($display) <= 120, 'Name zu lang.');
                $a->query('UPDATE users SET email=?,display_name=? WHERE id=?',
                    Accounts::email(trim($_POST['email'])), $display, $id);
                $a->query('UPDATE user_preferences SET timezone=? WHERE user_id=?', $_POST['timezone'], $id);
                $a->event('profile', $id);
                break;
            default:
                $a->manage($user, $action, $_POST);
        }
    }

    private function cleanup(): void {
        $this->accounts->query('DELETE FROM login_attempts WHERE attempted<NOW()-INTERVAL 15 MINUTE');
        $this->accounts->query('DELETE FROM security_events WHERE occurred_utc<NOW()-INTERVAL ? DAY', $this->config->auditDays);
        $this->accounts->query('DELETE FROM user_tokens WHERE expires<=NOW()');
        $this->accounts->query('DELETE s FROM user_sessions s LEFT JOIN user_tokens t ON t.session_id=s.id
            WHERE t.session_id IS NULL AND (s.touched<=NOW()-INTERVAL 1 HOUR OR s.started<=NOW()-INTERVAL 12 HOUR)');
    }

    private const DUMMY = '$argon2id$v=19$m=65536,t=4,p=1$dkNPZnVtMWxHb3pCcFd3cw$DhcE8RtEttQsOodTLDx2+44krXiVC71iDEWL4YbIuIg';
}
