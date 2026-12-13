<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Cycle\Database\Config\DriverConfig;
use Cycle\Database\Config\PDOConnectionConfig;
use Cycle\Database\Config\ProvidesSourceString;
use Cycle\Database\Config\Support\DataSourceName;
use Throwable;

/**
 * Registry for cache keys/tags that are read AND written from different
 * subsystems. A key that lives in a single class stays a private const there;
 * a key shared across files MUST be declared here so the writer and every
 * reader cannot drift apart on a string literal.
 */
final class CacheKeys
{
    /** Installed-modules snapshot used by ModulesManager + ORM schema dirs resolution. */
    public static function modulesAllDb(): string
    {
        return 'flute.modules.alldb.' . self::database();
    }

    /** Last GameLink heartbeat of a server (GameLink, server query, admin). */
    public static function linkServer(int $serverId): string
    {
        return 'link.server.' . $serverId . '.v1';
    }

    /** A GameLink event id already taken from this server (24 h dedupe). */
    public static function linkEvent(int $serverId, string $eventId): string
    {
        return 'link.event.' . $serverId . '.' . hash('sha256', $eventId);
    }

    /** Published Studio layers (PublishedSite reads, SitePublisher drops). */
    public const STUDIO_SITE_PUBLISHED = 'studio.site.published.v1';

    /** Watch on a freshly published site template (SkeletonHealth arms, counts fallbacks, drops). */
    public const STUDIO_SKELETON_HEALTH = 'studio.skeleton.health.v1';

    /** Boot migrations-guard result (DatabaseServiceProvider reads, HandlesMigrations drops on run/rollback). */
    public static function pendingMigrations(): string
    {
        return 'core.db.pending_migrations.v1.' . self::database();
    }

    /**
     * The database the site is connected to. A key describing what one database holds carries it, so a storage
     * directory left by another database is not read as this one's.
     */
    public static function database(): string
    {
        try {
            return self::databaseOf((array) config('database', []));
        } catch (Throwable) {
            return 'db.unknown';
        }
    }

    /**
     * @param array<string, mixed> $config the `database` config: driver, host, port, database name and table prefix
     *                                     of its default database are read, never credentials
     */
    public static function databaseOf(array $config): string
    {
        $alias = (string) ( $config['default'] ?? 'default' );
        $database = (array) ( $config['databases'][$alias] ?? [] );
        $driver = $config['connections'][$database['connection'] ?? $alias] ?? null;
        $connection = $driver instanceof DriverConfig ? $driver->connection : null;
        $fields = $connection === null ? [] : get_object_vars($connection);
        $dsn = $connection instanceof PDOConnectionConfig ? $connection->getDsn() : '';
        $parts = [
            $driver instanceof DriverConfig ? $driver->driver : '',
            (string) ( $fields['host'] ?? ( $dsn === '' ? '' : DataSourceName::read($dsn, 'host') ) ),
            (string) ( $fields['port'] ?? ( $dsn === '' ? '' : DataSourceName::read($dsn, 'port') ) ),
            (string) ( $fields['socket'] ?? '' ),
            $connection instanceof ProvidesSourceString ? $connection->getSourceString() : '',
            (string) ( $database['prefix'] ?? '' ),
        ];

        return 'db.' . substr(hash('sha256', implode("\0", $parts)), 0, 16);
    }

    /** Tag of the anonymous page cache, dropped by PageCacheStore::flush(); the stored pages themselves are files. */
    public const PAGE_CACHE_TAG = 'page_cache';

    /** Tag grouping every cache entry owned by one module. */
    public static function moduleTag(string $moduleKey): string
    {
        return 'module.' . $moduleKey;
    }
}
