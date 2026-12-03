<?php

use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\CacheManager;
use Flute\Core\Services\CacheWarmupService;
use Flute\Core\Support\ProjectPath;

if (!function_exists('cache_storage_path')) {
    /**
     * Resolve a path inside the storage directory.
     */
    function cache_storage_path(string $relative): string
    {
        if (function_exists('storage_path')) {
            return storage_path($relative);
        }

        if (defined('BASE_PATH')) {
            return BASE_PATH . 'storage/' . $relative;
        }

        return $relative;
    }
}

if (!function_exists('cache_epoch_path')) {
    function cache_epoch_path(): string
    {
        return CacheManager::epochPath();
    }
}

if (!function_exists('cache')) {
    /**
     * @throws DependencyException
     * @throws NotFoundException
     * @return AbstractCacheDriver|mixed
     */
    function cache(?string $key = null)
    {
        /** @var AbstractCacheDriver|null $instance */
        static $instance = null;
        static $epoch = null;

        $currentEpoch = $GLOBALS['flute_cache_epoch'] ?? null;
        if (!is_int($currentEpoch)) {
            $epochFile = cache_epoch_path();

            $currentEpoch = 0;
            $epochContent = @file_get_contents($epochFile);
            if (is_string($epochContent) && $epochContent !== '') {
                $currentEpoch = (int) trim($epochContent);
            }

            $GLOBALS['flute_cache_epoch'] = $currentEpoch;
        }

        if ($instance === null || $epoch !== $currentEpoch) {
            $cacheManager = app(CacheManager::class);
            try {
                $cacheManager->create((array) config('cache'));
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a broken cache config keeps the current adapter.
            }

            $instance = $cacheManager->getAdapter();
            $epoch = $currentEpoch;
        }

        return $key ? $instance->get($key) : $instance;
    }
}

if (!function_exists('cache_bump_epoch')) {
    function cache_bump_epoch(): int
    {
        $epochFile = cache_epoch_path();

        $currentEpoch = 0;
        $epochContent = @file_get_contents($epochFile);
        if (is_string($epochContent) && $epochContent !== '') {
            $currentEpoch = (int) trim($epochContent);
        }

        $next = $currentEpoch + 1;
        @file_put_contents($epochFile, (string) $next, LOCK_EX);
        $GLOBALS['flute_cache_epoch'] = $next;

        cache_sweep_old_epochs($currentEpoch);

        return $next;
    }
}

if (!function_exists('cache_sweep_old_epochs')) {
    function cache_sweep_old_epochs(int $beforeEpoch): void
    {
        $dirs = [
            ProjectPath::resolve(getenv('CACHE_DIRECTORY') ?: 'storage/app/cache'),
            cache_storage_path('app/cache_stale'),
        ];

        foreach ($dirs as $cacheDir) {
            if (!is_dir($cacheDir)) {
                continue;
            }

            $dh = @opendir($cacheDir);
            if ($dh === false) {
                continue;
            }

            while (( $entry = readdir($dh) ) !== false) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $cacheDir . DIRECTORY_SEPARATOR . $entry;
                if (!is_dir($path)) {
                    continue;
                }

                if (!preg_match('/(?:^|\\.)e(\d+)$/', $entry, $m)) {
                    continue;
                }

                if ((int) $m[1] < $beforeEpoch) {
                    cache_remove_tree($path);
                }
            }

            closedir($dh);
        }
    }
}

if (!function_exists('cache_remove_tree')) {
    function cache_remove_tree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        $dh = @opendir($path);
        if ($dh === false) {
            return;
        }

        while (( $entry = readdir($dh) ) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            cache_remove_tree($path . DIRECTORY_SEPARATOR . $entry);
        }
        closedir($dh);
        @rmdir($path);
    }
}

if (!function_exists('cache_warmup_mark')) {
    function cache_warmup_mark(): void
    {
        if (function_exists('app') && app()->has(CacheWarmupService::class)) {
            app(CacheWarmupService::class)->markNeeded();

            return;
        }

        $path = cache_storage_path('app/cache_warmup_needed');

        @mkdir(dirname($path), 0o755, true);
        @file_put_contents($path, (string) time(), LOCK_EX);
    }
}
