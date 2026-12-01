<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use Flute\Core\Cache\CacheManager;
use Flute\Core\Seo\AppIcons;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Storage\S3StorageDisk;
use Throwable;

/**
 * @phpstan-import-type Finding from DeliveryAdvisor
 * @phpstan-type Runtime array{ini: array<string, string|false>, opcache: null|false|array<string, mixed>, development: bool, docker: bool, performance: bool, cache_driver: string, cache_adapter: null|string, sapi: string, os: string, svg_without_renderer: bool, s3_without_sdk: bool}
 */
final class RuntimeAdvisor
{
    private const INI = [
        'memory_limit',
        'max_execution_time',
        'upload_max_filesize',
        'post_max_size',
        'opcache.enable',
        'opcache.validate_timestamps',
        'opcache.memory_consumption',
        'opcache.max_accelerated_files',
        'opcache.interned_strings_buffer',
        'opcache.jit_buffer_size',
        'open_basedir',
        'realpath_cache_size',
        'realpath_cache_ttl',
        'expose_php',
        'display_errors',
    ];

    /** @return Runtime */
    public static function current(): array
    {
        $ini = [];
        foreach (self::INI as $name) {
            $ini[$name] = ini_get($name);
        }

        $opcache = null;
        if (extension_loaded('Zend OPcache')) {
            // opcache.restrict_api or disable_functions hide the status: false = loaded, state unknown.
            $opcache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        }

        return [
            'ini' => $ini,
            'opcache' => is_array($opcache) || $opcache === false ? $opcache : null,
            'development' => (bool) config('app.development_mode'),
            'docker' => getenv('FLUTE_DOCKER') === '1',
            'performance' => (bool) config('app.is_performance'),
            'cache_driver' => strtolower((string) config('cache.driver', 'file')),
            'cache_adapter' => self::adapter(),
            'sapi' => PHP_SAPI,
            'os' => PHP_OS_FAMILY,
            'svg_without_renderer' => self::svgWithoutRenderer(),
            's3_without_sdk' => self::s3WithoutSdk(),
        ];
    }

    /**
     * @param  Runtime       $php
     * @return list<Finding>
     */
    public static function advise(array $php): array
    {
        $sapi = $php['sapi'];

        return array_values(array_filter([
            ...self::limits($php['ini'], $sapi),
            ...self::opcache($php),
            self::cache($php),
            $php['development'] || $php['performance']
                ? null
                : self::item('performance_mode', DeliveryAdvisor::WARNING),
            $php['development'] || $php['sapi'] !== 'apache2handler'
                ? null
                : self::item('sapi', DeliveryAdvisor::WARNING),
            // It switches the realpath cache off, so its size no longer matters.
            ...(
                (string) ( $php['ini']['open_basedir'] ?? '' ) !== ''
                    ? [self::item('open_basedir', DeliveryAdvisor::WARNING)]
                    : self::realpath($php['ini'], $sapi)
            ),
            self::on($php['ini']['expose_php']) ? self::ini($sapi, 'expose_php', DeliveryAdvisor::NOTICE) : null,
            !$php['development'] && self::on($php['ini']['display_errors'])
                ? self::ini($sapi, 'display_errors', DeliveryAdvisor::DANGER)
                : null,
            $php['svg_without_renderer']
                ? self::item(
                    'svg_renderer',
                    DeliveryAdvisor::NOTICE,
                    fix: ConfigSnippets::for('svg_renderer', $php['os'] === 'Darwin' ? 'brew' : 'shell'),
                )
                : null,
            $php['s3_without_sdk']
                ? self::item('storage_sdk', DeliveryAdvisor::WARNING, fix: ConfigSnippets::for('storage_sdk', 'shell'))
                : null,
        ]));
    }

    /**
     * @param  array<string, string|false> $ini
     * @return list<null|Finding>
     */
    private static function limits(array $ini, string $sapi): array
    {
        $memory = (string) $ini['memory_limit'];
        $time = (int) $ini['max_execution_time'];

        return [
            $memory !== '-1' && self::size($memory) < 128 ? self::ini($sapi, 'memory_limit', DeliveryAdvisor::WARNING, [
                    'value' => $memory,
                ]) : null,
            $time !== 0 && $time < 30 ? self::ini($sapi, 'max_execution_time', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $time,
                ]) : null,
            self::size((string) $ini['upload_max_filesize']) < 8
                ? self::ini($sapi, 'upload_max_filesize', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $ini['upload_max_filesize'],
                ])
                : null,
            self::size((string) $ini['post_max_size']) < 8
                ? self::ini($sapi, 'post_max_size', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $ini['post_max_size'],
                ])
                : null,
        ];
    }

    /**
     * @param  Runtime $php
     * @return list<null|Finding>
     */
    private static function opcache(array $php): array
    {
        $sapi = $php['sapi'];
        $status = $php['opcache'];
        if ($status === null) {
            return [
                self::ini($sapi, 'opcache', DeliveryAdvisor::WARNING),
                self::item('jit_no_opcache', DeliveryAdvisor::NOTICE),
            ];
        }

        $ini = $php['ini'];
        $enabled = $status === false
            ? self::on($ini['opcache.enable'])
            : (bool) ( $status['opcache_enabled'] ?? false );
        if (!$enabled) {
            return [self::ini($sapi, 'opcache', DeliveryAdvisor::WARNING)];
        }

        $memory = (int) $ini['opcache.memory_consumption'];
        $files = (int) $ini['opcache.max_accelerated_files'];
        $interned = (int) $ini['opcache.interned_strings_buffer'];
        $jit = (int) ( $status === false ? 0 : $status['jit']['buffer_size'] ?? 0 ) ?: self::size(
            (string) $ini['opcache.jit_buffer_size'],
        );

        return [
            // The Docker image checks timestamps on purpose: its cron and queue containers rewrite PHP files whose
            // cached copies they cannot drop in the web server's OPcache.
            !$php['development'] && !$php['docker'] && self::on($ini['opcache.validate_timestamps'])
                ? self::ini($sapi, 'opcache_validate', DeliveryAdvisor::WARNING)
                : null,
            $memory > 0 && $memory < 128 ? self::ini($sapi, 'opcache_memory', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $memory,
                ]) : null,
            $files > 0 && $files < 10000 ? self::ini($sapi, 'opcache_files', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $files,
                ]) : null,
            $interned > 0 && $interned < 16 ? self::ini($sapi, 'opcache_interned', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $interned,
                ]) : null,
            $jit === 0 && $ini['opcache.jit_buffer_size'] !== false
                ? self::ini($sapi, 'jit', DeliveryAdvisor::NOTICE)
                : null,
        ];
    }

    /**
     * @param  Runtime $php
     * @return null|Finding
     */
    private static function cache(array $php): ?array
    {
        $driver = $php['cache_driver'];

        return match (true) {
            $php['development'] => null,
            $driver === 'array' => self::item('cache_array', DeliveryAdvisor::DANGER),
            $driver === 'file' => self::item('cache_file', DeliveryAdvisor::WARNING),
            $driver === 'apcu' => self::item('cache_apcu', DeliveryAdvisor::WARNING),
            $php['cache_adapter'] !== null && stripos($php['cache_adapter'], $driver) === false => self::item(
                'cache_fallback',
                DeliveryAdvisor::DANGER,
                ['driver' => $driver],
            ),
            default => null,
        };
    }

    /**
     * @param  array<string, string|false> $ini
     * @return list<null|Finding>
     */
    private static function realpath(array $ini, string $sapi): array
    {
        $size = self::size((string) $ini['realpath_cache_size'], 1024);
        $ttl = (int) $ini['realpath_cache_ttl'];

        return [
            $size > 0 && $size < 4096 ? self::ini($sapi, 'realpath_cache', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $ini['realpath_cache_size'],
                ]) : null,
            $ttl > 0 && $ttl < 300 ? self::ini($sapi, 'realpath_cache_ttl', DeliveryAdvisor::NOTICE, [
                    'value' => (string) $ttl,
                ]) : null,
        ];
    }

    private static function svgWithoutRenderer(): bool
    {
        try {
            return AppIcons::svgWithoutRenderer();
        } catch (Throwable) {
            return false;
        }
    }

    private static function s3WithoutSdk(): bool
    {
        try {
            $filesystems = (array) config('filesystems');
        } catch (Throwable) {
            return false;
        }

        if (S3StorageDisk::sdkInstalled()) {
            return false;
        }

        $disks = (array) ( $filesystems['disks'] ?? [] );
        foreach ([$filesystems['default'] ?? 'local', $filesystems['backup_disk'] ?? '', PrivateFiles::DISK] as $name) {
            if (is_string($name) && $name !== '' && ( $disks[$name]['driver'] ?? $name ) === 's3') {
                return true;
            }
        }

        return false;
    }

    private static function adapter(): ?string
    {
        try {
            return get_class(app(CacheManager::class)->getAdapter());
        } catch (Throwable) {
            return null;
        }
    }

    private static function size(string $value, int $unit = 1048576): int
    {
        $value = trim($value);
        $bytes = (int) $value;
        $bytes *= match (strtoupper(substr($value, -1))) {
            'G' => 1073741824,
            'M' => 1048576,
            'K' => 1024,
            default => 1,
        };

        return intdiv($bytes, $unit);
    }

    private static function on(string|false $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, string> $params
     * @return Finding
     */
    private static function ini(string $sapi, string $key, string $severity, array $params = []): array
    {
        return self::item($key, $severity, $params, ConfigSnippets::php($key, $sapi));
    }

    /**
     * @param  array<string, string>                        $params
     * @param  null|array{target: string, snippet: string} $fix
     * @return Finding
     */
    private static function item(string $key, string $severity, array $params = [], ?array $fix = null): array
    {
        return ['key' => $key, 'severity' => $severity, 'params' => $params, 'fix' => $fix];
    }
}
