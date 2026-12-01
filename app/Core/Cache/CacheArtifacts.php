<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Flute\Core\Modules\Translation\Services\TranslationCache;
use Flute\Core\Template\Template;

/**
 * Catalog of on-disk cache artifacts; cache:clear, cache:prune and warmup iterate this list.
 *
 * Not listed: compiled optimize artifacts (storage/app/compiled, owned by
 * optimize/optimize:clear) and compiled routes/ORM schema (rotated by their
 * own services with stale-fallback logic).
 */
final class CacheArtifacts
{
    /**
     * Directories removed and recreated on every cache:clear.
     *
     * @return array<string,string> label => absolute path
     */
    public static function directories(): array
    {
        return [
            'serve-opcache' => storage_path('app/serve-opcache'),
            'app-cache' => storage_path('app/cache'),
            'app-cache-stale' => storage_path('app/cache_stale'),
            'css-cache' => public_path('assets/css/cache'),
            'css-cache-stale' => public_path('assets/css/cache_stale'),
            'js-cache' => public_path('assets/js/cache'),
            'js-cache-stale' => public_path('assets/js/cache_stale'),
            // Content-addressed: nothing overwrites an old entry, so these grow unless cleared here.
            'css-bundle' => public_path('assets/css/bundle'),
            'js-bundle' => public_path('assets/js/bundle'),
            'img-cache' => public_path('assets/img/cache'),
        ];
    }

    /**
     * Glob patterns removed on every cache:clear.
     *
     * @return array<string,string> label => glob pattern
     */
    public static function globs(): array
    {
        return [
            // Compiled translation catalogues must be rebuilt when modules
            // are installed/updated/removed.
            'blade-views' => Template::compiledDirectory() . '/*',
            'translations' => TranslationCache::catalogueDirectory() . '/*',
        ];
    }

    /**
     * Glob patterns removed only with cache:clear --full (expensive under load).
     *
     * @return array<string,string> label => glob pattern
     */
    public static function fullGlobs(): array
    {
        return [
            'proxies' => storage_path('app/proxies/*'),
            'logs' => storage_path('logs/*'),
        ];
    }

    /**
     * Directories swept for ".!XXXXX" orphan temp dirs left by interrupted
     * Symfony Filesystem::remove() calls.
     *
     * @return array<int,string>
     */
    public static function orphanSweepDirs(): array
    {
        return [
            storage_path('app'),
            storage_path('app/cache'),
            storage_path('app/cache_stale'),
            public_path('assets/css'),
            public_path('assets/js'),
            public_path('assets/img'),
        ];
    }
}
