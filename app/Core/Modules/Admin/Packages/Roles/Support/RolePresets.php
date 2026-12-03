<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Core\Authorization\PermissionRegistry;

/**
 * Named permission starting points for the roles editor.
 *
 * Resolved against the live permission catalog, so a module's declared permission lands in the matching preset.
 * Presets are only a client-side starting point; RoleWriter's escalation guard decides what is actually granted.
 *
 * Denylist-driven: MODERATOR is everything but money and control over the site, JUNIOR is read-only plus a small operational base.
 */
final class RolePresets
{
    public const JUNIOR = 'junior';
    public const MODERATOR = 'moderator';
    public const ADMIN = 'admin';

    /**
     * Infrastructure, money and config permissions of the core left out of the moderator and junior presets.
     *
     * @var list<string>
     */
    private const SENSITIVE = [
        'admin.boss',
        'admin.system',
        'admin.modules',
        'admin.gateways',
        'admin.payments',
        'admin.permissions',
        'admin.roles',
        'admin.update',
        'admin.themes',
        'admin.templates',
        'admin.currency',
        'admin.navigation',
        'admin.footer',
        'admin.servers',
        'admin.platform',
        'admin.socials',
        'admin.payments.confirm',
        'admin.staff_kpi.payout',
        'sections.theme',
        'sections.packs',
        'sections.css',
    ];

    /**
     * Included in the junior preset although not a `.view`/`.read` name.
     *
     * @var list<string>
     */
    private const JUNIOR_BASE = [
        'admin',
        'admin.users.view',
        'admin.journal',
        'admin.stats',
        'admin.search',
    ];

    /** The core's own list, plus what a module declared `sensitive` (or what implies one that is). */
    public static function isSensitive(string $name): bool
    {
        return in_array($name, self::SENSITIVE, true) || app(PermissionRegistry::class)->isSensitive($name);
    }

    /**
     * @return list<string> preset keys in display order
     */
    public static function keys(): array
    {
        return [self::JUNIOR, self::MODERATOR, self::ADMIN];
    }

    /**
     * @param list<string> $catalog every existing permission name
     *
     * @return array<string, array<string, true>> preset key => {name => true}
     */
    public static function memberSets(array $catalog): array
    {
        $sets = [];
        foreach (self::keys() as $preset) {
            $members = [];
            foreach (self::resolve($preset, $catalog) as $name) {
                $members[$name] = true;
            }
            $sets[$preset] = $members;
        }

        return $sets;
    }

    /**
     * @param list<string> $catalog
     *
     * @return list<string>
     */
    public static function resolve(string $preset, array $catalog): array
    {
        return match ($preset) {
            self::ADMIN => array_values($catalog),
            self::MODERATOR => array_values(array_filter(
                $catalog,
                static fn(string $name): bool => !self::isSensitive($name),
            )),
            self::JUNIOR => array_values(array_filter(
                $catalog,
                static fn(string $name): bool => (
                    !self::isSensitive($name)
                    && (
                        in_array($name, self::JUNIOR_BASE, true)
                        || str_ends_with($name, '.view')
                        || str_ends_with($name, '.read')
                    )
                ),
            )),
            default => [],
        };
    }
}
