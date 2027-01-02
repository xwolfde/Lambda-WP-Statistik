<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

final class AccountTabs {
    public const LABELS = [
        'profile'=>'Profil und Zeitzone',
        'password'=>'Passwort',
        'factor'=>'TOTP und Ersatzcodes',
        'sessions'=>'Sitzungen',
        'views'=>'Ansichten verwalten',
        'guests'=>'Gastzugänge',
        'deletion'=>'Konto löschen',
    ];

    public static function selected(mixed $requested, mixed $action): string {
        return match ($action) {
            'profile','password','factor'=>$action,
            'prepare_deletion','cancel_deletion','delete_account'=>'deletion',
            'revoke','all'=>'sessions',
            'cancel'=>'factor',
            'save_view'=>'views',
            'add_guest','invite_guest','remove_guest'=>'guests',
            default=>is_string($requested) && isset(self::LABELS[$requested]) ? $requested : 'profile',
        };
    }
}
