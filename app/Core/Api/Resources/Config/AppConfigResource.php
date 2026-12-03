<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Admin\Packages\Social\Support\SteamAuthProvisioner;
use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Authoritative allow-list for the `app` namespace. Array-valued keys are read-only here: the admin form manages them.
 */
final class AppConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'app';
    }

    public function title(): string
    {
        return 'Application settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::string('name')->writable()->rules('required|string')->describe('Site name'),
            FieldSpec::string('url')->writable()->elevated()->rules('required|url')->describe('Canonical site URL'),
            FieldSpec::string('timezone')->writable()->rules('required|timezone'),
            FieldSpec::string('steam_api')
                ->sensitive()
                ->writable()
                ->elevated()
                ->rules('nullable|string|max-str-len:128')
                ->describe('Steam Web API key (write-only; setting it enables Steam sign-in)'),
            FieldSpec::int('steam_cache_duration')->writable()->rules('nullable|integer'),
            FieldSpec::string('footer_description')->writable()->rules('nullable|string'),
            FieldSpec::string('footer_additional')->writable()->rules('nullable|string'),
            FieldSpec::string('keywords')->writable()->rules('nullable|string'),
            FieldSpec::string('description')->writable()->rules('nullable|string'),
            FieldSpec::string('robots')->writable()->rules('required|string'),
            FieldSpec::bool('change_theme')->writable(),
            FieldSpec::string('default_theme')->writable()->rules('nullable|string'),
            FieldSpec::string('flute_key')->locked()->describe('Install license key — never mutable via API'),

            FieldSpec::bool('maintenance_mode')->writable(),
            FieldSpec::string('maintenance_title')->writable()->rules('nullable|string'),
            FieldSpec::string('maintenance_message')->writable()->rules('nullable|string'),
            FieldSpec::bool('maintenance_show_timer')->writable(),
            FieldSpec::string('maintenance_end_time')->writable()->rules('nullable|string'),
            FieldSpec::array('maintenance_allowed_roles')->describe('Managed through the admin form'),

            FieldSpec::bool('is_performance')->writable(),
            FieldSpec::bool('cron_mode')->writable()->elevated(),
            FieldSpec::bool('auto_update')->writable()->elevated(),
            FieldSpec::bool('create_backup')->writable()->elevated(),
            FieldSpec::bool('convert_to_webp')->writable(),
            FieldSpec::bool('csrf_enabled')->writable()->elevated(),
            FieldSpec::bool('development_mode')->writable()->elevated(),
            FieldSpec::bool('debug')->writable()->elevated(),
            FieldSpec::array('debug_ips')->describe('Managed through the admin form'),
            FieldSpec::bool('share')->writable()->elevated(),
            FieldSpec::bool('flute_copyright')->writable(),
            FieldSpec::bool('discord_link_roles')->writable(),

            FieldSpec::bool('auth_enabled')->writable()->elevated(),
            FieldSpec::bool('profile_enabled')->writable(),
            FieldSpec::bool('balance_enabled')->writable(),
            FieldSpec::bool('notifications_enabled')->writable(),
            FieldSpec::bool('notifications_popup_enabled')->writable(),
            FieldSpec::bool('notifications_sound_enabled')->writable(),
        ];
    }

    public function afterWrite(array $changedFields): array
    {
        if (!in_array('steam_api', $changedFields, true)) {
            return [];
        }

        return (
            ( new SteamAuthProvisioner() )->ensureFor((string) config('app.steam_api', ''))
                ? ['steam_auth_enabled' => true]
                : []
        );
    }
}
