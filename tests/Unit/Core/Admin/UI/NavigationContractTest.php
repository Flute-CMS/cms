<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ProductShell;
use Flute\Tests\Support\FluteTestCase;

/**
 * The shell navigation is the only admin IA (the legacy sidebar and its
 * `admin-menu` config are gone), so every entry it advertises has to be real:
 *
 *  - each href (and `also` deep link) is backed by a registered admin route;
 *  - each item declares the very permission its page enforces, or the sidebar
 *    would offer links that answer 403.
 *
 * Source-level checks — no app bootstrap, no database.
 */
final class NavigationContractTest extends FluteTestCase
{
    public function testEveryNavigationHrefHasARoute(): void
    {
        $routes = self::registeredAdminRoutes();

        foreach (ProductShell::navigationItems() as $item) {
            if (!empty($item['external'])) {
                continue; // leaves the panel — not an admin route
            }

            $paths = array_merge([$item['href']], array_map('strval', $item['also'] ?? []));

            foreach ($paths as $path) {
                self::assertArrayHasKey(
                    $path,
                    $routes,
                    "nav item '{$item['key']}' points at {$path}, which no admin route registers",
                );
            }
        }
    }

    public function testEveryNavigationItemMatchesItsPagePermission(): void
    {
        $routes = self::registeredAdminRoutes();

        foreach (ProductShell::navigationItems() as $item) {
            $page = $routes[$item['href']] ?? null;

            if ($page === null) {
                continue; // covered by the route test above
            }

            $permission = self::pagePermission($page);

            if ($permission === null) {
                continue; // computed permission — nothing to compare against
            }

            self::assertSame(
                $permission,
                $item['permission'],
                "nav item '{$item['key']}' declares '{$item['permission']}' but {$page} enforces '{$permission}'",
            );
        }
    }

    /**
     * Admin destinations registered through `Router::page()` / `Router::screen()`,
     * mapped to the class that serves them. Parameterised routes are skipped —
     * navigation only ever links to list-level pages.
     *
     * @return array<string, string> path => page class short name
     */
    private static function registeredAdminRoutes(): array
    {
        $routes = [];

        foreach (self::routeFiles() as $file) {
            $source = (string) file_get_contents($file);

            preg_match_all(
                '/(?:Router::|router\(\)->)(?:page|screen)\(\s*(?<url>\'[^\']+\'|[A-Za-z\\\\]+::[A-Za-z_]+)\s*,\s*(?<class>[A-Za-z\\\\]+)::class/',
                $source,
                $matches,
                PREG_SET_ORDER,
            );

            foreach ($matches as $match) {
                $url = self::resolveUrl($match['url'], $source, dirname($file));

                if ($url === null || str_contains($url, '{')) {
                    continue;
                }

                $routes[$url] = $match['class'];
            }
        }

        return $routes;
    }

    /**
     * @return list<string>
     */
    private static function routeFiles(): array
    {
        $files = glob(self::projectPath('app/Core/Modules/Admin/Packages/*/routes.php')) ?: [];
        $providers = glob(self::projectPath('app/Core/Modules/Studio/Providers/*.php')) ?: [];

        return array_values(array_merge($files, $providers));
    }

    /**
     * Literal urls come through as-is; `Page::URL` constants are read from the
     * class that declares them.
     */
    private static function resolveUrl(string $token, string $source, string $dir): ?string
    {
        if (str_starts_with($token, "'")) {
            return trim($token, "'");
        }

        [$class, $constant] = explode('::', $token, 2);
        $class = ltrim($class, '\\');
        $path = self::classFile($class, $source);

        if ($path === null) {
            return null;
        }

        if (
            preg_match(
                '/const\s+' . preg_quote($constant, '/') . "\s*=\s*'([^']+)'/",
                (string) file_get_contents($path),
                $m,
            ) === 1
        ) {
            return $m[1];
        }

        return null;
    }

    /**
     * Resolve a short class name to its file through the `use` statement that
     * imported it (PSR-4: `Flute\` => `app/`).
     */
    private static function classFile(string $shortName, string $source): ?string
    {
        if (preg_match('/^use\s+([A-Za-z0-9_\\\\]*\\\\' . preg_quote($shortName, '/') . ');$/m', $source, $m) !== 1) {
            return null;
        }

        // PSR-4: `Flute\Admin\` => app/Core/Modules/Admin/, `Flute\` => app/.
        $relative = str_starts_with($m[1], 'Flute\\Admin\\')
            ? 'Core/Modules/Admin/' . substr($m[1], strlen('Flute\\Admin\\'))
            : substr($m[1], strlen('Flute\\'));
        $path = self::projectPath('app/' . str_replace('\\', '/', $relative) . '.php');

        return is_file($path) ? $path : null;
    }

    /**
     * The literal permission a page enforces, or null when it computes one.
     */
    private static function pagePermission(string $shortName): ?string
    {
        $matches = [];
        foreach (self::pageFiles() as $file) {
            if (basename($file, '.php') === $shortName) {
                $matches[] = $file;
            }
        }

        if (count($matches) !== 1) {
            return null;
        }

        $source = (string) file_get_contents($matches[0]);

        if (preg_match('/function permission\(\)[^{]*\{\s*return\s+\'([^\']+)\';/', $source, $m) === 1) {
            return $m[1];
        }

        // `return self::PERMISSION;` — follow the constant in the same class.
        if (
            preg_match('/function permission\(\)[^{]*\{\s*return\s+self::([A-Z_]+);/', $source, $m) === 1
            && preg_match('/const\s+' . preg_quote($m[1], '/') . "\s*=\s*'([^']+)'/", $source, $c) === 1
        ) {
            return $c[1];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function pageFiles(): array
    {
        $patterns = [
            'app/Core/Modules/Admin/Packages/*/Pages/*.php',
            'app/Core/Modules/Studio/Admin/*.php',
        ];

        $files = [];
        foreach ($patterns as $pattern) {
            $files = array_merge($files, glob(self::projectPath($pattern)) ?: []);
        }

        return $files;
    }
}
