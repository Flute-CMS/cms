<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Players\Contracts\AdminNavProvider;
use Flute\Core\Players\Values\NavContribution;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * A module's #[AdminNav] contributions folded into one sidebar row: the first is where the row leads,
 * every one becomes a tab of the module's screens.
 *
 * @phpstan-import-type NavItem from ProductShell
 */
final class ModuleNav
{
    /**
     * Contributions keyed by the module that made them; a provider outside every module keys by its class.
     *
     * @return array<string, list<NavContribution>>
     */
    public static function contributions(): array
    {
        $byOwner = [];
        try {
            $providers = app(SurfaceRegistry::class)->providersAs(SurfaceKeys::ADMIN_NAV, AdminNavProvider::class);
        } catch (Throwable) {
            return [];
        }

        foreach ($providers as $provider) {
            try {
                $items = $provider->navItems();
            } catch (Throwable) {
                continue;
            }

            $owner = SettingsPlacement::ownerOf($provider);
            $owner = $owner !== '' ? $owner : $provider::class;
            foreach ($items as $item) {
                if ($item instanceof NavContribution) {
                    $byOwner[$owner][] = $item;
                }
            }
        }

        foreach ($byOwner as $owner => $items) {
            usort($items, static fn(NavContribution $a, NavContribution $b): int => $a->order <=> $b->order);
            $byOwner[$owner] = $items;
        }

        return $byOwner;
    }

    /**
     * One row per module, keyed by core group.
     *
     * @return array<string, list<array{order: int, item: NavItem}>>
     */
    public static function rows(): array
    {
        $rows = [];
        foreach (self::contributions() as $owner => $items) {
            $first = $items[0];
            $tabs = array_map(static fn(NavContribution $c): array => ProductShell::item(
                $c->key,
                $c->label,
                $c->icon,
                $c->href,
                $c->permission,
                $c->advanced,
            ), $items);

            $row = ProductShell::item(
                $first->key,
                count($items) > 1 ? self::title($owner, $first->label) : $first->label,
                $first->icon,
                $first->href,
                $first->permission,
                $first->advanced,
                also: [
                    ...array_map(static fn(NavContribution $c): string => $c->href, array_slice($items, 1)),
                    ...( class_exists($owner) ? [] : [SettingsPlacement::modulePath($owner)] ),
                ],
                external: !str_starts_with((string) parse_url($first->href, PHP_URL_PATH), '/admin'),
            );
            $row['tabs'] = count($items) > 1 ? $tabs : [];
            $row['owner'] = class_exists($owner) ? '' : $owner;
            $rows[$first->group][] = ['order' => $first->order, 'item' => $row];
        }

        return $rows;
    }

    /**
     * The module that owns a sidebar row reached by this path, '' when none. A row that is a filtered view of a shared
     * screen (`/admin/inbox?…source=x`) owns it only while the request carries that filter.
     *
     * @param array<mixed> $query
     */
    public static function ownerOfPath(string $path, array $query = []): string
    {
        foreach (self::contributions() as $owner => $items) {
            foreach ($items as $item) {
                parse_str((string) parse_url($item->href, PHP_URL_QUERY), $wants);
                if (
                    rtrim((string) parse_url($item->href, PHP_URL_PATH), '/') === rtrim($path, '/')
                    && array_replace_recursive($query, $wants) == $query
                ) {
                    return class_exists($owner) ? '' : $owner;
                }
            }
        }

        return '';
    }

    private static function title(string $owner, string $fallback): string
    {
        try {
            $modules = app(ModuleManager::class);

            return $modules->issetModule($owner) ? $modules->getModule($owner)->title() : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }
}
