<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Support;

use Flute\Core\App;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Theme\ThemeManager;
use Throwable;

/** The install in six lines for a bug report: versions and drivers only, nothing that names the site, a path or a key. */
final class AboutDiagnostics
{
    /** @param array<string, mixed> $server AboutSystemHelper::getServerInfo() */
    public static function text(array $server): string
    {
        $modules = [];
        foreach (app(ModuleManager::class)->getActive() as $module) {
            $modules[] = $module->name . ' ' . ( $module->installedVersion ?? $module->version );
        }

        return self::format([
            'server' => (string) ( $server['server_software'] ?? '' ),
            'database' => self::database((string) ( $server['database'] ?? '' )),
            'os' => (string) ( $server['operating_system'] ?? '' ),
            'theme' => self::theme(),
            'modules' => $modules,
            'cache' => (string) config('cache.driver', 'file'),
            'debug' => (bool) config('app.debug'),
        ]);
    }

    /** @param array{server: string, database: string, os: string, theme: string, modules: list<string>, cache: string, debug: bool} $facts */
    public static function format(array $facts): string
    {
        $modules = $facts['modules'];
        sort($modules, SORT_NATURAL | SORT_FLAG_CASE);

        return implode("\n", [
            'Flute ' . App::VERSION,
            'PHP ' . PHP_VERSION . ', ' . $facts['server'] . ', ' . $facts['database'],
            'OS: ' . $facts['os'],
            'Theme: ' . $facts['theme'],
            'Modules: ' . ( $modules === [] ? 'none' : implode(', ', $modules) ),
            'Cache: ' . $facts['cache'] . ', Debug: ' . ( $facts['debug'] ? 'on' : 'off' ),
        ]);
    }

    /** "MySQL 8.0.36" or "MariaDB 10.11.6"; the bare driver when the server does not answer VERSION(). */
    private static function database(string $driver): string
    {
        try {
            $row = db()->query('SELECT VERSION() AS v')->fetch();
        } catch (Throwable) {
            return $driver;
        }

        $raw = is_array($row) ? (string) ( $row['v'] ?? '' ) : '';
        preg_match('/\d+\.\d+(?:\.\d+)?/', (string) preg_replace('/^5\.5\.5-/', '', $raw), $version);
        $name = stripos($raw, 'mariadb') !== false ? 'MariaDB' : $driver;

        return trim($name . ' ' . ( $version[0] ?? '' ));
    }

    private static function theme(): string
    {
        try {
            $theme = app(ThemeManager::class)->getThemeInfo();
        } catch (Throwable) {
            return 'unknown';
        }

        return $theme->name . ' ' . $theme->version;
    }
}
