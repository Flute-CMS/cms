<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

/**
 * Structural metadata for the admin chrome: the top-level IA and the permission-filtered projections the shell, palette and breadcrumbs read.
 * No globals, so it stays unit-testable without an app bootstrap.
 *
 * @phpstan-type NavFallback array{permission: string, href?: string, label?: string, icon?: string, also?: list<string>}
 * @phpstan-type NavItem array{key: string, label: string, icon: string, href: string, permission: string, advanced: bool, count: ?int, hot: bool, also: list<string>, fallback: ?NavFallback, external: bool, tabs?: list<array{key: string, label: string, icon: string, href: string, permission: string}>, owner?: string}
 * @phpstan-type NavGroup array{key: string, label: string, collapsed?: bool, icon?: string, group?: ?string, items: list<NavItem>}
 */
final class ProductShell
{
    /**
     * Always on: the shell is the only chrome; legacy module screens keep the Platform compat path regardless.
     */
    public static function enabled(): bool
    {
        return true;
    }

    /**
     * Grouped product navigation wired to real admin routes; items without a backing route are omitted.
     * @return list<NavGroup>
     */
    public static function navigation(): array
    {
        return ShellNavigation::definition();
    }

    /**
     * @param list<string> $also
     * @param NavFallback|null $fallback
     * @return NavItem
     */
    public static function item(
        string $key,
        string $label,
        string $icon,
        string $href,
        string $permission,
        bool $advanced = false,
        ?int $count = null,
        bool $hot = false,
        array $also = [],
        ?array $fallback = null,
        bool $external = false,
    ): array {
        return [
            // `fallback` (permission/href/label/icon overrides) is shown instead
            // when the actor lacks `permission` but holds the fallback's one.
            'fallback' => $fallback,
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'href' => $href,
            'permission' => $permission,
            'advanced' => $advanced,
            'count' => $count,
            'hot' => $hot,
            'also' => $also,
            'external' => $external,
        ];
    }

    /**
     * @return list<NavItem>
     */
    public static function navigationItems(): array
    {
        $items = [];
        foreach (self::navigation() as $group) {
            foreach ($group['items'] as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Drops items whose `permission` the actor rejects, then groups left empty. Advanced items stay; Simple mode is resolved client-side via `data-mode`.
     * @param callable(string):bool $can
     * @return list<NavGroup>
     */
    public static function navigationFor(callable $can): array
    {
        $groups = [];
        foreach (self::withSurfaceNav(self::navigation()) as $group) {
            $visible = [];
            foreach ($group['items'] as $item) {
                try {
                    if (( $item['tabs'] ?? [] ) !== []) {
                        $item = self::withVisibleTabs($item, $can);
                        if ($item !== null) {
                            $visible[] = $item;
                        }
                    } elseif ($can($item['permission'])) {
                        $visible[] = $item;
                    } elseif ($item['fallback'] !== null && $can($item['fallback']['permission'])) {
                        $visible[] = [...$item, ...$item['fallback']];
                    }
                } catch (\Throwable) {
                    // @mago-expect lint:no-empty-catch-clause — an item whose permission check throws stays hidden.
                }
            }

            if ($visible !== []) {
                $group['items'] = $visible;
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * A folded module row keeps the tabs the actor may open and leads to the first of them.
     *
     * @param NavItem $item
     * @param callable(string):bool $can
     * @return NavItem|null
     */
    private static function withVisibleTabs(array $item, callable $can): ?array
    {
        $all = $item['tabs'] ?? [];
        $tabs = array_values(array_filter($all, static fn(array $tab): bool => $can($tab['permission'])));
        if ($tabs === []) {
            return null;
        }

        $hrefs = static fn(array $list): array => array_map(static fn(array $tab): string => $tab['href'], $list);
        $item['also'] = array_values(array_unique([
            ...$hrefs(array_slice($tabs, 1)),
            ...array_diff($item['also'], $hrefs($all)),
        ]));
        $item['tabs'] = $tabs;
        $item['href'] = $tabs[0]['href'];
        $item['permission'] = $tabs[0]['permission'];

        return $item;
    }

    /**
     * Whole navigation an actor can reach, permission-filtered. A module section declaring a core group folds into it.
     *
     * @param callable(string):bool $can
     * @return list<NavGroup>
     */
    public static function navigationTree(callable $can): array
    {
        $groups = self::navigationFor($can);

        $index = [];
        foreach ($groups as $gi => $group) {
            $index[$group['key']] = $gi;
        }

        foreach (self::moduleNavigation() as $moduleGroup) {
            $visible = [];
            foreach ($moduleGroup['items'] as $item) {
                try {
                    if ($can($item['permission'])) {
                        $visible[] = $item;
                    } elseif ($item['fallback'] !== null && $can($item['fallback']['permission'])) {
                        $visible[] = [...$item, ...$item['fallback']];
                    }
                } catch (\Throwable) {
                    // @mago-expect lint:no-empty-catch-clause — an item whose permission check throws stays hidden.
                }
            }

            if ($visible === []) {
                continue;
            }

            $target = $moduleGroup['group'] ?? null;
            if ($target !== null && isset($index[$target])) {
                $merged = $groups[$index[$target]];
                $merged['items'] = array_merge($merged['items'], $visible);
                $groups[$index[$target]] = $merged;

                continue;
            }

            $moduleGroup['items'] = $visible;
            $groups[] = $moduleGroup;
        }

        return $groups;
    }

    /**
     * {@see navigationTree()} flattened to destinations, de-duped by path.
     *
     * @param callable(string):bool $can
     * @return list<NavItem>
     */
    public static function navigationDestinations(callable $can): array
    {
        $seen = [];
        $items = [];

        foreach (self::navigationTree($can) as $group) {
            foreach ($group['items'] as $item) {
                $path = self::normalizePath((string) ( $item['href'] ?? '' ));
                if ($path === '' || isset($seen[$path])) {
                    continue;
                }

                $seen[$path] = true;
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Overlays count/hot badges onto the navigation by item key; the host resolves them lazily so query cost stays out of the shell.
     * @param list<NavGroup> $groups
     * @param array<string, array{count: ?int, hot?: bool}> $badges key => badge data
     * @return list<NavGroup>
     */
    public static function withCounts(array $groups, array $badges): array
    {
        return array_map(static function (array $group) use ($badges): array {
            $group['items'] = array_map(static function (array $item) use ($badges): array {
                $badge = $badges[$item['key']] ?? null;
                if ($badge !== null) {
                    $item['count'] = $badge['count'];
                    $item['hot'] = (bool) ( $badge['hot'] ?? false );
                }

                return $item;
            }, $group['items']);

            return $group;
        }, $groups);
    }

    /**
     * Merges #[AdminNav] contributions into the core IA groups; an unknown group is appended so nothing is dropped.
     * Returns the base navigation untouched when the registry is unavailable.
     *
     * @param list<NavGroup> $base
     * @return list<NavGroup>
     */
    private static function withSurfaceNav(array $base): array
    {
        if (!function_exists('app')) {
            return $base;
        }

        $knownGroups = [];
        foreach ($base as $gi => $group) {
            $knownGroups[$group['key']] = $gi;
        }

        foreach (ModuleNav::rows() as $groupKey => $entries) {
            usort($entries, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
            $items = array_map(static fn(array $e): array => $e['item'], $entries);

            if (isset($knownGroups[$groupKey])) {
                $merged = $base[$knownGroups[$groupKey]];
                $merged['items'] = array_merge($merged['items'], $items);
                $base[$knownGroups[$groupKey]] = $merged;

                continue;
            }

            $base[] = [
                'key' => 'surface-' . $groupKey,
                'label' => 'admin.shell.nav.' . $groupKey,
                'items' => $items,
            ];
        }

        return $base;
    }

    /**
     * Legacy modules register through getMenuItems(); their sections are appended as shell groups so they stay reachable.
     *
     * A section that declares a core group key (`group` on every one of its menu
     * items) is reported with that key so {@see navigationTree()} can fold it
     * into the matching core group instead of an own Modules section.
     *
     * Container-agnostic guard: returns [] when the app container or the
     * factory is unavailable (bare unit runtime, early CLI boot).
     *
     * @return list<array{key: string, label: string, icon: string, group: ?string, items: list<NavItem>}>
     */
    public static function moduleNavigation(): array
    {
        if (!function_exists('app')) {
            return [];
        }

        try {
            $factory = app(\Flute\Admin\AdminPackageFactory::class);
            $sections = $factory->getModuleMenuItems();
        } catch (\Throwable) {
            return [];
        }

        // Paths already owned by the core IA must not reappear under Modules.
        $corePaths = self::coreNavPaths();

        $groups = [];
        foreach ($sections as $si => $section) {
            $items = [];
            foreach ((array) ( $section['items'] ?? [] ) as $ii => $item) {
                foreach (self::flattenModuleItem($item, "module-{$si}-{$ii}") as $flat) {
                    $path = self::normalizePath($flat['href']);
                    if ($path !== '' && isset($corePaths[$path])) {
                        continue;
                    }
                    $items[] = $flat;
                }
            }

            $seen = [];
            $unique = [];
            foreach ($items as $flat) {
                $path = self::normalizePath($flat['href']);
                if ($path !== '' && isset($seen[$path])) {
                    continue;
                }
                if ($path !== '') {
                    $seen[$path] = true;
                }
                $unique[] = $flat;
            }

            if ($unique === []) {
                continue;
            }

            $label = self::stringOrFirst($section['title'] ?? '');

            $group = $section['group'] ?? null;

            // A module's own icon is the first icon of its menu; the shared puzzle glyph
            // is left for the section entry and for modules that ship no icon at all.
            $icon = '';
            foreach ($unique as $flat) {
                if (( $flat['icon'] ?? '' ) !== '') {
                    $icon = (string) $flat['icon'];

                    break;
                }
            }

            $groups[] = [
                'key' => 'module-' . $si,
                'label' => $label !== '' ? $label : 'admin.shell.nav.modules',
                'icon' => $icon !== '' ? $icon : 'sl.linear.widget',
                'group' => is_string($group) && $group !== '' ? $group : null,
                'items' => $unique,
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, true>
     */
    private static function coreNavPaths(): array
    {
        $paths = [];
        foreach (self::navigationItems() as $item) {
            $paths[self::normalizePath($item['href'])] = true;
            foreach ((array) ( $item['also'] ?? [] ) as $also) {
                $p = self::normalizePath((string) $also);
                if ($p !== '') {
                    $paths[$p] = true;
                }
            }
        }

        return $paths;
    }

    /**
     * The nav item the current path belongs to: an exact href/also match, else the longest prefix. The bare /admin (Home) only matches exactly.
     * shell-product-trail.js mirrors this for client-side navigation.
     *
     * @param iterable<array{items: list<array{href?: string, also?: list<string>}>}> $groups
     */
    public static function activeHref(iterable $groups, ?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        $byQuery = self::queryMatch($groups, $path);
        if ($byQuery !== null) {
            return $byQuery;
        }
        $path = self::normalizePath($path);
        $best = null;
        $bestLength = -1;

        // A row that leads to the screen beats a row that only lists it among its `also`.
        foreach ($groups as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $href = (string) ( $item['href'] ?? '' );
                if (self::normalizePath($href) === $path) {
                    return $href;
                }
            }
        }

        foreach ($groups as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $href = (string) ( $item['href'] ?? '' );
                foreach ([$href, ...( (array) ( $item['also'] ?? [] ) )] as $candidate) {
                    $candidate = self::normalizePath((string) $candidate);
                    if ($candidate === $path) {
                        return $href;
                    }
                    $prefix = $candidate !== '/admin' && str_starts_with($path, $candidate . '/');
                    if ($prefix && strlen($candidate) > $bestLength) {
                        $best = $href;
                        $bestLength = strlen($candidate);
                    }
                }
            }
        }

        return $best;
    }

    /**
     * Two rows may open one screen with different filters; the row whose query the URL carries wins.
     *
     * @param iterable<array{items: list<array{href?: string}>}> $groups
     */
    private static function queryMatch(iterable $groups, string $path): ?string
    {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $current);
        if ($current === []) {
            return null;
        }

        foreach ($groups as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $href = (string) ( $item['href'] ?? '' );
                parse_str((string) parse_url($href, PHP_URL_QUERY), $wanted);
                if (
                    $wanted !== []
                    && self::normalizePath($href) === self::normalizePath($path)
                    && array_replace_recursive($current, $wanted) === $current
                ) {
                    return $href;
                }
            }
        }

        return null;
    }

    private static function normalizePath(string $href): string
    {
        $path = (string) ( parse_url($href, PHP_URL_PATH) ?: $href );
        $path = '/' . ltrim($path, '/');

        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $item
     * @return list<NavItem>
     */
    private static function flattenModuleItem(array $item, string $key): array
    {
        $flat = [];

        $url = self::stringOrFirst($item['url'] ?? '');
        if ($url !== '' && $url !== '#') {
            $path = (string) ( parse_url($url, PHP_URL_PATH) ?: $url );
            $flat[] = self::item(
                $key,
                self::stringOrFirst($item['title'] ?? $path),
                self::stringOrFirst($item['icon'] ?? 'sl.linear.widget'),
                $path,
                self::stringOrFirst($item['permission'] ?? 'admin'),
            );
        }

        foreach ((array) ( $item['children'] ?? [] ) as $ci => $child) {
            if (!is_array($child)) {
                continue;
            }

            foreach (self::flattenModuleItem($child, $key . '-' . $ci) as $childFlat) {
                $flat[] = $childFlat;
            }
        }

        return $flat;
    }

    /**
     * Legacy modules may return Stringable urls, translation arrays or permission lists; take the first scalar.
     */
    private static function stringOrFirst(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value === [] ? '' : reset($value);
        }

        if (is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return '';
    }

    public static function tokensStylesheetPath(): string
    {
        return __DIR__ . '/../Resources/css/admin-ui-tokens.css';
    }

    /**
     * @return array<string, string> group => CSS custom-property prefix
     */
    public static function tokenGroups(): array
    {
        return [
            'color' => '--ui-color-',
            'space' => '--ui-space-',
            'radius' => '--ui-radius-',
            'font' => '--ui-font-',
            'shadow' => '--ui-shadow-',
            'zindex' => '--ui-z-',
            'motion' => '--ui-motion-',
        ];
    }
}
