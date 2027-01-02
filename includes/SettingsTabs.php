<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

final class SettingsTabs {
    public const LABELS = [
        'general' => 'Allgemein',
        'views' => 'Ansichten verwalten',
        'pages' => 'Website',
        'tenants' => 'Mandanten',
        'system' => 'Systemverwaltung',
    ];

    public const TEMPLATES = [
        'views' => 'settings-views.php',
        'pages' => 'page-editor.php',
        'tenants' => 'settings-tenants.php',
        'system' => 'settings-system.php',
    ];

    public static function forAction(array $input): ?string {
        return match ($input['action'] ?? '') {
            'save_settings' => 'general',
            'save_view' => 'views',
            'save_website', 'save_page' => 'pages',
            'tenant', 'create_owner', 'remove_legacy', 'delete_tenant', 'role' => 'tenants',
            'create' => empty($input['tenant']) ? 'system' : 'tenants',
            'enabled', 'system', 'reset' => 'system',
            default => null,
        };
    }
}
