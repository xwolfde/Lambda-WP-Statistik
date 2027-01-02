<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Guest credentials authorize one personal view, never an owner session. */
final class GuestAccess {
    public function __construct(private Accounts $store) {
    }

    public function choices(int $owner): array {
        $choices = [];
        $views = new DashboardViews($this->store, $owner);
        foreach ((new Dashboard($this->store, $owner))->devices(true) as $series => $device) {
            foreach ($views->read($device) as $view) {
                if (!$view['system'] && $view['layout']) {
                    $choices[$series . ':' . $view['id']] = implode(' · ', [
                        $device['tenant'], $device['plant'], $device['label'], $view['title'],
                    ]);
                }
            }
        }
        return $choices;
    }

    public function create(int $owner, array $input): void {
        $choice = $input['choice'] ?? '';
        Accounts::check(isset($this->choices($owner)[$choice]), 'Bitte eine eigene Ansicht auswählen.');
        [$tenant, $device, $series, $dashboard] = array_map('intval', explode(':', $choice));
        $email = Accounts::email(trim($input['email'] ?? ''));
        $hash = Accounts::password($input['password'] ?? '');
        $this->store->query('INSERT INTO guest_access(invitation,tenant_id,owner_id,dashboard_id,device_id,series_id,email,password_hash)
            VALUES(?,?,?,?,?,?,?,?)', bin2hex(random_bytes(16)), $tenant, $owner, $dashboard, $device, $series, $email, $hash);
        $this->store->event('guest_created', $owner, null, $tenant);
    }

    public function owned(int $owner): array {
        return $this->store->query("SELECT g.invitation,g.email,g.tenant_id,d.title,i.name
            FROM guest_access g JOIN dashboards d ON d.tenant_id=g.tenant_id AND d.id=g.dashboard_id AND d.owner_id=g.owner_id
            JOIN devices v ON v.tenant_id=g.tenant_id AND v.id=g.device_id
            JOIN installations i ON i.tenant_id=v.tenant_id AND i.id=v.installation_id
            JOIN tenant_memberships m ON m.tenant_id=g.tenant_id AND m.user_id=g.owner_id
            WHERE g.owner_id=? AND m.active AND m.role_key='admin' ORDER BY g.email,d.title", $owner)->fetchAll(\PDO::FETCH_UNIQUE);
    }

    public function manage(int $owner, array $input, string $url): void {
        $key = $input['invitation'] ?? '';
        $item = $this->owned($owner)[$key] ?? null;
        Accounts::check($item, 'Gastzugang nicht verfügbar.');
        if ($input['action'] === 'remove_guest') {
            Accounts::check(($input['confirm'] ?? '') === 'yes', 'Bitte den Widerruf bestätigen.');
            $this->store->query('DELETE FROM guest_access WHERE invitation=? AND owner_id=?', $key, $owner);
            $this->store->event('guest_revoked', $owner, null, $item['tenant_id']);
            return;
        }
        Accounts::check(self::validUrl($url), 'Bitte die öffentliche HTTPS-Adresse konfigurieren.');
        $link = rtrim($url, '/') . '/?guest=' . $key;
        $body = "Du hast einen Gastzugang zur Wärmepumpenstatistik erhalten.\r\n\r\n"
            . "Anmeldung: $link\r\n\r\nVerwende diese E-Mail-Adresse und das separat mitgeteilte Passwort.";
        Accounts::check(function_exists('mail') && @mail($item['email'], 'Einladung zur Heizungsstatistik', $body,
            ['Content-Type'=>'text/plain; charset=UTF-8']), 'Mailversand nicht möglich. Bitte den Anmeldelink separat weitergeben.');
        $this->store->event('guest_invited', $owner, null, $item['tenant_id']);
    }

    public static function validUrl(string $url): bool {
        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with($url, 'https://')
            && !strpbrk($url, '?#@');
    }

    public function lookup(string $key): ?array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key)) {
            return null;
        }
        return $this->store->query("SELECT g.* FROM guest_access g
            JOIN users u ON u.id=g.owner_id AND u.enabled
            JOIN tenant_memberships m ON m.tenant_id=g.tenant_id AND m.user_id=g.owner_id
            JOIN dashboards d ON d.tenant_id=g.tenant_id AND d.id=g.dashboard_id AND d.owner_id=g.owner_id
            WHERE g.invitation=? AND m.active AND m.role_key='admin'
            AND EXISTS (SELECT 1 FROM dashboard_widgets w WHERE w.tenant_id=g.tenant_id AND w.dashboard_id=g.dashboard_id
                AND w.device_id=g.device_id AND w.series_id=g.series_id)", $key)->fetch() ?: null;
    }

    public function current(array $session): ?array {
        if ($session['started'] <= time() - 43200 || $session['touched'] <= time() - 3600) {
            return null;
        }
        $grant = $this->lookup($session['key']);
        if (!$grant || $grant['generation'] !== $session['generation']) {
            return null;
        }
        $_SESSION['guest']['touched'] = time();
        return [
            'owner'=>$grant['owner_id'],
            'series'=>implode(':', [$grant['tenant_id'], $grant['device_id'], $grant['series_id']]),
            'view'=>'v' . $grant['dashboard_id'],
        ];
    }
}
