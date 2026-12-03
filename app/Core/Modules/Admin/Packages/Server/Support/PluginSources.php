<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Services\DatabaseService;
use Throwable;

/**
 * Saved databases a plugin connection can reuse instead of retyping credentials.
 */
final class PluginSources
{
    /**
     * Connections whose credentials may seed a new one: this server first, then the site's others, one per target.
     *
     * @return array<int, DatabaseConnection>
     */
    public static function all(Server $server, ?DatabaseConnection $except): array
    {
        $all = DatabaseConnection::query()->load('server')->orderBy('id', 'DESC')->fetchAll();
        usort(
            $all,
            static fn($a, $b): int => ( $b->server?->id === $server->id ) <=> ( $a->server?->id === $server->id ),
        );

        $out = [];
        $seen = [];
        foreach ($all as $conn) {
            $add = $conn->getAdditional();
            $target =
                ( $add['host'] ?? '' )
                . ':'
                . ( $add['port'] ?? '' )
                . '/'
                . $conn->dbname
                . '@'
                . ( $add['user'] ?? '' );
            if ($conn->id === $except?->id || isset($seen[$target]) || count($out) >= 5) {
                continue;
            }
            $seen[$target] = true;
            $out[(int) $conn->id] = $conn;
        }

        return $out;
    }

    /**
     * For a plugin that can tell its own database, only the saved ones that hold its tables.
     *
     * @return array<int, string> connection id => picker label
     */
    public static function labels(Server $server, ?DatabaseConnection $except, string $plugin = ''): array
    {
        $out = [];
        foreach (self::all($server, $except) as $source) {
            if (self::checkOf($plugin) !== null && self::lacks($plugin, $source)) {
                continue;
            }
            $add = $source->getAdditional();
            $out[(string) $source->id] = __('admin-server.plugins.connect.same_as', [
                '%name%' => IntegrationCatalog::plugin($source->integration)['label'],
                '%where%' => $source->dbname . ' · ' . ( $add['host'] ?? '' ) . ':' . ( $add['port'] ?? '' ),
            ]);
        }

        return $out;
    }

    /** Whether the module behind the plugin can tell its database from another one. */
    public static function verifies(string $plugin): bool
    {
        return self::checkOf($plugin) !== null;
    }

    /**
     * A table the plugin needs and this database lacks, as the registering module names it (`check` in
     * its integration meta); null when every table is there, the plugin names none; `$unreachable` when the database does not open.
     *
     * @param array<string, mixed> $values driver, host, port, database, user, password
     */
    public static function missingTable(string $plugin, array $values, ?string $unreachable = null): ?string
    {
        $check = self::checkOf($plugin);
        if ($check === null) {
            return null;
        }
        try {
            // The owner already reaches this host from the plugin form; a local database is the usual case.
            $missing = $check(app(DatabaseService::class)->ephemeral($values, true, true));
        } catch (Throwable) {
            return $unreachable;
        }

        return is_string($missing) && $missing !== '' ? $missing : null;
    }

    private static function lacks(string $plugin, DatabaseConnection $source): bool
    {
        if ($source->lastStatus() === 'error') {
            return true;
        }
        $values = self::credentials($source);
        $key =
            'admin.server.plugin_fit.'
            . md5($plugin . '|' . $source->id . '|' . $values['host'] . '|' . $values['database']);
        $cached = cache()->get($key);
        if (is_bool($cached)) {
            return $cached;
        }
        // A database that does not open is no fit to preselect either.
        $lacks = self::missingTable($plugin, $values, '') !== null;
        cache()->set($key, $lacks, 300);

        return $lacks;
    }

    private static function checkOf(string $plugin): ?callable
    {
        $check = $plugin === ''
            ? null
            : app(DatabaseService::class)->registeredIntegrations()[$plugin]['check'] ?? null;

        return is_callable($check) ? $check : null;
    }

    /** @return array{driver: string, host: string, port: string, database: string, user: string, password: string} */
    public static function credentials(DatabaseConnection $from): array
    {
        $add = $from->getAdditional();

        return [
            'driver' => (string) ( $add['driver'] ?? 'mysql' ),
            'host' => (string) ( $add['host'] ?? '' ),
            'port' => (string) ( $add['port'] ?? '' ),
            'database' => (string) $from->dbname,
            'user' => (string) ( $add['user'] ?? '' ),
            'password' => (string) ( $add['password'] ?? '' ),
        ];
    }
}
