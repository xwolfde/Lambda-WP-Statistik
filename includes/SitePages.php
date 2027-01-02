<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Installation-wide public text. No HTML, account references or live profile fields. */
final class SitePages {
    public const TITLES = [
        'impressum' => 'Impressum',
        'datenschutz' => 'Datenschutz',
        'barrierefreiheit' => 'Barrierefreiheit',
    ];

    public function __construct(private Accounts $accounts) {
    }

    public static function requested(): ?string {
        $slug = $_GET['page'] ?? null;
        return is_string($slug) && isset(self::TITLES[$slug]) ? $slug : null;
    }

    public static function defaults(string $name = '', string $email = ''): array {
        $name = $name ?: '[Vollständigen Namen ergänzen]';
        $email = $email ?: '[Kontaktadresse ergänzen]';
        return [
            'impressum' => <<<TEXT
Betreiber dieser Website

$name
[Straße und Hausnummer]
[Postleitzahl und Ort]
[Land]

Kontakt
E-Mail: $email
TEXT,
            'datenschutz' => <<<TEXT
Verantwortlich für diese Website ist der im Impressum genannte Betreiber. Dort findest du auch die Kontaktadresse für Fragen zu deinen Daten.

Anmeldung und Kontoverwaltung

Die Anwendung speichert Benutzernamen, E-Mail-Adressen, optional einen Namen, die Profilzeitzone, Zugriffsrechte und Sicherheitsdaten zur Anmeldung. Sie protokolliert sicherheitsrelevante Vorgänge und begrenzt Fehlversuche anhand von Prüfsummen der IP-Adresse und des Benutzernamens.

Auswertung

Die Anwendung dient der Auswertung von Wärmepumpendaten. Zeitliche Verbrauchsmuster können Rückschlüsse auf die Nutzung eines Gebäudes erlauben.

[Hosting, Serverprotokolle, Rechtsgrundlagen, Empfänger, Speicherfristen und Betroffenenrechte für diese Installation ergänzen.]
TEXT,
            'barrierefreiheit' => <<<TEXT
Diese Erklärung betrifft die Bedienung der Webanwendung zur Auswertung von Wärmepumpendaten.

Stand der Prüfung

[Datum, Prüfmethode, Ergebnis und bekannte Barrieren ergänzen.]

Eine Barriere melden

Wenn du Inhalte nicht erreichen oder Funktionen nicht bedienen kannst, schreibe bitte an die im Impressum genannte Kontaktadresse. Nenne möglichst die betroffene Seite und beschreibe, bei welchem Schritt das Problem auftritt. Sende keine Passwörter oder Anmeldecodes.

[Bei Bedarf Angaben zum Durchsetzungsverfahren ergänzen.]
TEXT,
        ];
    }

    public function all(): array {
        try {
            return $this->accounts->query('SELECT slug,content,revision FROM site_pages')->fetchAll(\PDO::FETCH_UNIQUE);
        } catch (\PDOException $error) {
            if (($error->errorInfo[1] ?? 0) !== 1146) {
                throw $error;
            }
            return [];
        }
    }

    /** Fill gaps only. Concurrent initialization must never replace an edited text. */
    public function initialize(): void {
        $missing = array_diff_key(self::TITLES, $this->all());
        if (!$missing) {
            return;
        }
        $admin = $this->accounts->query('SELECT display_name,email FROM users
            WHERE enabled AND system_admin ORDER BY id LIMIT 1')->fetch();
        Accounts::check($admin);
        $name = trim($admin['display_name']);
        $texts = self::defaults($name, $admin['email']);
        foreach (array_keys($missing) as $slug) {
            $this->accounts->query('INSERT INTO site_pages(slug,content) VALUES(?,?)
                ON DUPLICATE KEY UPDATE revision=revision', $slug, $texts[$slug]);
        }
    }

    public function save(array $actor, string $slug, string $text, string $revision): void {
        Accounts::check($actor['system_admin'] && isset(self::TITLES[$slug]));
        $text = trim(str_replace("\r\n", "\n", $text));
        Accounts::check($text !== '' && mb_check_encoding($text) && mb_strlen($text) <= 15000,
            'Bitte 1 bis 15.000 Zeichen eingeben.');
        Accounts::check(ctype_digit($revision));
        $updated = $this->accounts->query('UPDATE site_pages SET content=?,revision=revision+1 WHERE slug=? AND revision=?',
            $text, $slug, $revision);
        Accounts::check($updated->rowCount(), 'Die Seite wurde zwischenzeitlich geändert. Bitte den aktuellen Text prüfen.');
        $this->accounts->event('page_' . $slug, $actor['id']);
    }
}
