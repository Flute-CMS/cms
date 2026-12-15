<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\MainSettings\Services\DatabaseConnectionTester;
use Flute\Core\Database\Entities\DatabaseConnection;

/**
 * One place that turns server DB credentials into a live handshake verdict.
 *
 * Shared by the "test before saving" form button and the per-row test of an
 * already stored connection so both speak the same driver dialect: the tester
 * keys PostgreSQL as `postgres` while the rest of the stack (installer, entity,
 * saver) uses `pgsql` — the translation belongs here, not in every caller.
 */
final class DbConnectionProbe
{
    /** @return true|string true on success, the driver error otherwise */
    public function probe(
        string $driver,
        string $host,
        int $port,
        string $database,
        string $user,
        string $password,
    ): true|string {
        // Host and database go into the PDO DSN: a `;` there would append DSN parameters of its own.
        if (
            !in_array($driver, DbConnectionSaver::DRIVERS, true)
            || $host === ''
            || $port < 1
            || $database === ''
            || preg_match('/[;\x00-\x1f]/', $host . $database) === 1
        ) {
            return __('admin-server.db.test.invalid');
        }

        $result = app(DatabaseConnectionTester::class)->testDatabaseConnection(
            $driver === 'pgsql' ? 'postgres' : $driver,
            $host,
            $port,
            $database,
            $user,
            $password,
        );

        return $result === true ? true : self::explain((string) $result, $host, $port, $database, $user);
    }

    /** The driver's error in plain words; an unknown one keeps the driver text. */
    private static function explain(string $error, string $host, int $port, string $database, string $user): string
    {
        $has = static fn(string $pattern): bool => preg_match('~' . $pattern . '~i', $error) === 1;
        $vars = ['%host%' => $host, '%port%' => $port, '%database%' => $database, '%user%' => $user];

        $reason = match (true) {
            $has('getaddrinfo|could not translate host|name or service not known|name does not resolve') => 'host',
            $has('timed out|timeout expired') => 'timeout',
            $has('refused|\\[200[23]\\]') => 'refused',
            $has('\\[1045\\]|authentication failed|role "[^"]*" does not exist') => 'denied',
            $has('\\[1049\\]|database "[^"]*" does not exist') => 'no_database',
            $has('\\[1044\\]|permission denied for database') => 'no_access',
            default => null,
        };

        return (
            $reason === null
                ? __('admin-server.plugins.connect.failed', ['%error%' => $error])
                : __('admin-server.db.reason.' . $reason, $vars)
        );
    }

    /**
     * The stored password fills an empty field only while the other credentials match the stored target, so it never reaches another host.
     *
     * @param array<string, mixed> $target driver, host, port, database, user
     */
    public static function reusablePassword(?DatabaseConnection $stored, array $target): string
    {
        if ($stored === null) {
            return '';
        }

        $additional = $stored->getAdditional();
        $same =
            (string) ( $target['driver'] ?? '' ) === (string) ( $additional['driver'] ?? '' )
            && (string) ( $target['host'] ?? '' ) === (string) ( $additional['host'] ?? '' )
            && (int) ( $target['port'] ?? 0 ) === (int) ( $additional['port'] ?? 0 )
            && (string) ( $target['user'] ?? '' ) === (string) ( $additional['user'] ?? '' )
            && (string) ( $target['database'] ?? '' ) === $stored->dbname;

        return $same ? (string) ( $additional['password'] ?? '' ) : '';
    }

    /**
     * Probes a stored connection and caches the verdict on the entity; the list shows it without reconnecting.
     *
     * @return true|string
     */
    public function probeStored(DatabaseConnection $connection): true|string
    {
        $additional = $connection->getAdditional();

        $result = $this->probe(
            (string) ( $additional['driver'] ?? '' ),
            (string) ( $additional['host'] ?? '' ),
            (int) ( $additional['port'] ?? 0 ),
            (string) $connection->dbname,
            (string) ( $additional['user'] ?? '' ),
            (string) ( $additional['password'] ?? '' ),
        );

        $connection->recordCheck($result === true, $result === true ? null : $result);

        return $result;
    }
}
