<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Template\CachingViewFinder;
use Throwable;

/**
 * Single owner of every theme cache key, so writers and invalidators cannot drift apart.
 */
final class ThemeCacheKeys
{
    /** theme.json payloads discovered on disk (ThemeManager::loadAllThemesJson). */
    public const JSON_DATA = 'flute.themes.json_data';

    /** Theme/ThemeSettings rows snapshot (SyncsThemesWithDatabase::getAssocThemes). */
    public const DB_ROWS = 'flute.themes.db_rows';

    /** Global layout cache owned by PageManager; theme switches must bust it. */
    public const GLOBAL_LAYOUT = 'flute.global.layout';

    /**
     * Drop every theme cache. Never throws: a broken cache backend must not break the calling flow.
     */
    public static function flushAll(): void
    {
        foreach ([self::JSON_DATA, self::DB_ROWS, self::GLOBAL_LAYOUT] as $key) {
            try {
                cache()->deleteImmediately($key);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a broken cache backend must not break the calling flow.
            }
        }

        CachingViewFinder::bump();

        try {
            PageCacheStore::flush();
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('Could not invalidate cached pages after a theme change', ['exception' => $e]);
            }
        }
    }

    /**
     * Drop only the database rows snapshot, used mid-sync when it is known to be stale.
     */
    public static function flushDbRows(): void
    {
        try {
            cache()->deleteImmediately(self::DB_ROWS);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a broken cache backend must not break the calling flow.
        }
    }
}
