<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Services;

use Flute\Core\Database\Entities\CrashGroup;
use Flute\Core\Delivery\RuntimeAdvisor;
use Flute\Core\Delivery\ServerEnvironment;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\SystemHealth\EnvironmentProbes;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/**
 * What support needs to know about the machine, sent with the platform sync. Versions, limits, states and code
 * places only: no paths outside the engine, no exception messages, no configuration values, nothing about users.
 */
final class SiteEnvironment
{
    private const WEB_TTL = 3600;

    private const EXTENSIONS = [
        'pdo',
        'mbstring',
        'json',
        'openssl',
        'curl',
        'fileinfo',
        'ctype',
        'tokenizer',
        'zip',
        'gd',
        'intl',
        'simplexml',
        'xml',
        'session',
        'bcmath',
        'gmp',
    ];

    /**
     * The sync mostly runs from cron, where PHP has other settings than the pages, so a page request leaves them here.
     *
     * @param array<string, mixed> $server
     */
    public static function rememberWeb(array $server, ?string $file = null): void
    {
        $file ??= self::file();
        if ((int) @filemtime($file) > ( time() - self::WEB_TTL )) {
            return;
        }

        // The mark goes first: the requests arriving meanwhile do not collect the same.
        if (!@touch($file)) {
            return;
        }

        $json = json_encode(['web' => self::web($server), 'checks' => self::checks()]);
        if ($json !== false) {
            @file_put_contents($file, $json, LOCK_EX);
        }
    }

    /** @return array<string, mixed> a part that could not be read is absent */
    public static function report(?string $file = null): array
    {
        $kept = json_decode((string) @file_get_contents($file ?? self::file()), true);
        $report = is_array($kept) ? $kept : [];

        foreach ([
            self::machine(...),
            self::engine(...),
            self::cron(...),
            self::crashes(...),
            self::off(...),
        ] as $part) {
            try {
                $report += $part();
            } catch (Throwable $e) {
                logs('platform')->info('Site environment is incomplete: ' . $e->getMessage());
            }
        }

        return ['at' => time()] + $report;
    }

    /** A place inside the engine, or the bare file name: the path above it can name the owner. */
    public static function place(?string $file, ?int $line): string
    {
        if ($file === null || $file === '') {
            return '';
        }

        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/';
        $file = str_starts_with($file, $base) ? substr($file, strlen($base)) : basename($file);

        return $file . ( $line === null ? '' : ':' . $line );
    }

    /**
     * @param  array<string, mixed> $server
     * @return array<string, mixed>
     */
    private static function web(array $server): array
    {
        $env = ServerEnvironment::detect($server);
        $runtime = RuntimeAdvisor::current();
        $opcache = $runtime['opcache'];
        $ini = $runtime['ini'];
        // Its value is a list of server paths.
        $ini['open_basedir'] = (string) $ini['open_basedir'] === '' ? 'off' : 'on';

        return [
            'at' => time(),
            'php' => PHP_VERSION,
            'sapi' => $env->sapi,
            'server' => $env->server,
            'protocol' => $env->protocol,
            'cdn' => (string) $env->cdn,
            'worker' => $env->worker,
            'proxied' => $env->proxied,
            'https' => $env->secure,
            'thread_safe' => (bool) PHP_ZTS,
            'ioncube' => PackageRuntime::loaderLoaded() ? PackageRuntime::loaderVersion() ?? 'on' : '',
            'opcache' => match (true) {
                $opcache === null => 'off',
                $opcache === false => 'hidden',
                ( $opcache['cache_full'] ?? false ) === true => 'full',
                default => ( $opcache['opcache_enabled'] ?? false ) === true ? 'on' : 'off',
            },
            'opcache_used_mb' => is_array($opcache)
                ? max(0, intdiv((int) ( $opcache['memory_usage']['used_memory'] ?? 0 ), 1048576))
                : 0,
            'jit' => is_array($opcache) && (int) ( $opcache['jit']['buffer_size'] ?? 0 ) > 0,
            'ini' => array_map(strval(...), array_filter($ini, static fn($value): bool => $value !== false)),
            'missing' => array_values(array_filter(
                self::EXTENSIONS,
                static fn(string $name): bool => !extension_loaded($name),
            )),
            'advice' => array_values(array_map(
                static fn(array $item): string => (string) $item['key'],
                RuntimeAdvisor::advise($runtime),
            )),
        ];
    }

    /** @return list<array{key: string, status: string, reason: string}> */
    private static function checks(): array
    {
        $checks = [];
        foreach (EnvironmentProbes::ALL as $class) {
            try {
                $probe = app($class);
                $result = $probe->check();
                $checks[] = [
                    'key' => $probe->key(),
                    'status' => $result->status,
                    'reason' => (string) ( $result->details['reason'] ?? '' ),
                ];
            } catch (Throwable) {
                $checks[] = [
                    'key' => substr((string) strrchr($class, '\\'), 1),
                    'status' => 'fail',
                    'reason' => 'crashed',
                ];
            }
        }

        return $checks;
    }

    /** @return array<string, mixed> */
    private static function machine(): array
    {
        preg_match('/MemTotal:\s+(\d+)\s*kB/', (string) @file_get_contents('/proc/meminfo'), $memory);
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;

        return [
            'os' => PHP_OS_FAMILY,
            'arch' => php_uname('m'),
            'docker' => getenv('FLUTE_DOCKER') === '1',
            'disk_free_mb' => (int) ( (float) @disk_free_space(BASE_PATH) / 1048576 ),
            'disk_mb' => (int) ( (float) @disk_total_space(BASE_PATH) / 1048576 ),
            'memory_mb' => intdiv((int) ( $memory[1] ?? 0 ), 1024),
            'load' => round((float) ( $load[0] ?? 0 ), 2),
        ];
    }

    /** @return array<string, mixed> */
    private static function engine(): array
    {
        return [
            'db' => self::database(),
            'cache' => (string) config('cache.driver', 'file'),
            'theme' => app(ThemeManager::class)->getCurrentTheme(),
            'locale' => (string) config('lang.locale', ''),
            'timezone' => date_default_timezone_get(),
            'channel' => (string) config('platform.channel', 'stable'),
            'debug' => (bool) config('app.debug') || (bool) config('app.development_mode'),
        ];
    }

    private static function database(): string
    {
        $row = db()->query('SELECT VERSION() AS v')->fetch();
        $version = is_array($row) ? (string) ( $row['v'] ?? '' ) : '';
        preg_match('/(?:^|-|\s)(\d+\.\d+(?:\.\d+)?)/', preg_replace('/^5\.5\.5-/', '', $version) ?? '', $m);
        $name = match (true) {
            stripos($version, 'mariadb') !== false => 'mariadb',
            stripos($version, 'postgres') !== false => 'pgsql',
            default => 'mysql',
        };

        return $name . '-' . ( $m[1] ?? '' );
    }

    /** @return array<string, mixed> */
    private static function cron(): array
    {
        $tasks = app(TaskScheduler::class);

        return [
            'cron_at' => $tasks->lastHeartbeat()?->getTimestamp() ?? 0,
            'cron_stale' => $tasks->isCronStale(),
        ];
    }

    /** @return array{crashes: list<array<string, mixed>>} */
    private static function crashes(): array
    {
        $crashes = [];
        foreach (CrashGroup::query()
            ->where('resolvedAt', null)
            ->orderBy('lastSeen', 'DESC')
            ->limit(15)
            ->fetchAll() as $group) {
            $crashes[] = [
                // An anonymous class carries its file in the name.
                'class' => explode("\0", $group->exceptionClass)[0],
                'at' => self::place($group->file, $group->line),
                'source' => $group->source,
                'count' => $group->count,
                'first' => $group->firstSeen->getTimestamp(),
                'last' => $group->lastSeen->getTimestamp(),
            ];
        }

        return ['crashes' => $crashes];
    }

    /** @return array{off: list<array{slug: string, version: string, status: string}>} installed modules that do not run */
    private static function off(): array
    {
        $off = [];
        foreach (app(ModuleManager::class)->getModules() as $module) {
            if ($module->status === ModuleManager::DISABLED || $module->licenceWithheld) {
                $off[] = [
                    'slug' => strtolower($module->key),
                    'version' => $module->installedVersion ?? $module->version,
                    'status' => $module->licenceWithheld ? 'withheld' : $module->status,
                ];
            }
        }

        return ['off' => $off];
    }

    private static function file(): string
    {
        return storage_path('app/site-environment.json');
    }
}
