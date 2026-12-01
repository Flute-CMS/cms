<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\DriverConfig;
use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySQLTcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig as PostgresTcpConnectionConfig;
use Cycle\Database\Config\PostgresDriverConfig;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager as CycleDatabaseManager;
use Cycle\Database\Driver\MySQL\MySQLDriver;
use Exception;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Support\EphemeralMySQLDriver;
use Flute\Core\Resilience\PublicHost;
use Flute\Core\Services\Concerns\ManagesIntegrations;
use Flute\Core\Services\Concerns\ResolvesLegacyConnections;
use Flute\Core\Services\Exceptions\PrivateDatabaseHostException;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseService
{
    use ManagesIntegrations;
    use ResolvesLegacyConnections;

    public array $cachedConnections;

    /**
     * Pool of opened external connections for the current request, keyed by
     * "{connectionId}:{dbname}". Lets repeated lookups reuse one DBAL/PDO
     * instead of rebuilding it per call.
     *
     * @var array<string, DatabaseInterface>
     */
    private static array $pool = [];

    private const EPHEMERAL_CONNECT_TIMEOUT = 5;

    public static function flushModesCache(): void
    {
        self::$modesCache = [];
        self::$connectionsCache = [];
        self::$pool = [];
    }

    /**
     * THE one call to open a ready-to-use external database.
     *
     * With a server → resolves the connection bound to that server for the given
     * integration. Without a server → resolves a SHARED connection (server_id IS
     * NULL preferred, else the first one with this integration). Built lazily and
     * pooled for the request — no config() mutation, no disk writes.
     *
     * @throws Exception when no matching connection exists
     */
    public function open(string $integration, int|Server|null $server = null): DatabaseInterface
    {
        $serverId = $server instanceof Server ? $server->id : $server;

        if ($serverId !== null) {
            return $this->openExternal($this->requireConnection($integration, $serverId));
        }

        return $this->openExternal($this->requireShared($integration));
    }

    /**
     * @deprecated Use {@see open()} / $server->db($integration) / db_for($integration, $serverId).
     */
    public function connection(string $integration, int $serverId): DatabaseInterface
    {
        return $this->open($integration, $serverId);
    }

    /**
     * Resolve the connection bound to one server for an integration.
     *
     * @throws Exception when there is no usable connection
     */
    private function requireConnection(string $integration, int $serverId): DatabaseConnection
    {
        $conn = DatabaseConnection::query()
            ->with('server', ['where' => ['id' => $serverId]])
            ->where('integration', $integration)
            ->fetchOne();

        if (!$this->isValidMode($conn)) {
            $name = $conn->dbname ?? '(unknown)';
            throw new Exception(
                "No usable database connection '{$integration}' for server #{$serverId} (db '{$name}').",
            );
        }

        return $conn;
    }

    /**
     * Resolve a SHARED (community-wide) connection for an integration: a
     * server-less row wins, else the first row with this integration.
     *
     * @throws Exception when no connection exists for the integration
     */
    private function requireShared(string $integration): DatabaseConnection
    {
        $all = DatabaseConnection::query()->load('server')->where('integration', $integration)->fetchAll();

        $conn = null;
        foreach ($all as $candidate) {
            if ($candidate->server === null) {
                $conn = $candidate;
                break;
            }
        }
        $conn ??= $all[0] ?? null;

        if ($conn === null) {
            throw new Exception("No shared database connection found for integration '{$integration}'.");
        }

        return $conn;
    }

    /**
     * Build (lazily, cached) an isolated DBAL for the given DatabaseConnection
     * and return its DatabaseInterface.
     *
     * Two modes, decided by the connection's stored settings:
     *  - self-contained: `additional` carries host/port/user/password — an
     *    isolated CycleDatabaseManager is built on the fly (no config writes);
     *  - legacy: `additional` has no host but `dbname` matches a database
     *    already registered in config('database') — that connection is reused.
     *
     * @throws Exception when the connection is neither self-contained nor registered
     */
    public function openExternal(DatabaseConnection $conn): DatabaseInterface
    {
        $key = $conn->id . ':' . $conn->dbname;

        if (isset(self::$pool[$key])) {
            return self::$pool[$key];
        }

        $additional = $conn->getAdditional();

        // Legacy flow: a database already registered in config('database').
        if (empty($additional['host']) && config("database.databases.{$conn->dbname}")) {
            return self::$pool[$key] = db($conn->dbname);
        }

        if (empty($additional['host'])) {
            throw new Exception(
                "DatabaseConnection '{$conn->dbname}' has no host in its settings "
                . "and is not registered in config('database').",
            );
        }

        $driverConfig = self::buildDriverConfig($additional, $conn->dbname);

        $dbal = new CycleDatabaseManager(new DatabaseConfig([
            'default' => $conn->dbname,
            'databases' => [
                $conn->dbname => [
                    'connection' => $conn->dbname,
                    'prefix' => (string) ( $additional['prefix'] ?? '' ),
                ],
            ],
            'connections' => [$conn->dbname => $driverConfig],
        ]));

        return self::$pool[$key] = $dbal->database($conn->dbname);
    }

    /**
     * A one-off connection to a database described by typed-in credentials (an
     * import from another engine): never pooled, never stored, read-only unless
     * asked otherwise. Connects at once, so a wrong address fails here.
     *
     * A host that is not publicly routable is refused unless `$allowPrivateHost`:
     * the caller sets it only after an administrator confirmed the internal
     * address under a re-confirmed login.
     *
     * @param array{driver?: string, host?: string, port?: int|string, database?: string, user?: string, password?: string, prefix?: string, charset?: string} $dsn
     *
     * @throws InvalidArgumentException host or database missing
     * @throws PrivateDatabaseHostException internal address without the confirmation
     * @throws RuntimeException the server refused the connection (credentials are not in the message)
     */
    public function ephemeral(array $dsn, bool $readonly = true, bool $allowPrivateHost = false): DatabaseInterface
    {
        $host = trim((string) ( $dsn['host'] ?? '' ));
        $database = trim((string) ( $dsn['database'] ?? '' ));
        if ($host === '' || $database === '') {
            throw new InvalidArgumentException('An ephemeral connection needs a host and a database.');
        }

        if (!$allowPrivateHost && PublicHost::resolve($host) === null) {
            throw new PrivateDatabaseHostException($host);
        }

        $dsn['options'] = [PDO::ATTR_TIMEOUT => self::EPHEMERAL_CONNECT_TIMEOUT];

        $dbal = new CycleDatabaseManager(new DatabaseConfig([
            'default' => 'ephemeral',
            'databases' => ['ephemeral' => [
                'connection' => 'ephemeral',
                'prefix' => (string) ( $dsn['prefix'] ?? '' ),
            ]],
            'connections' => ['ephemeral' => self::driverConfig($dsn, $database, $readonly, ephemeral: true)],
        ]));

        $db = $dbal->database('ephemeral');

        try {
            $db->getDriver()->connect();
        } catch (Throwable $e) {
            $secrets = array_filter([(string) ( $dsn['password'] ?? '' ), (string) ( $dsn['user'] ?? '' )]);

            throw new RuntimeException(
                'Could not connect to the database: ' . str_replace($secrets, '***', $e->getMessage()),
            );
        }

        return $db;
    }

    /**
     * @deprecated Use {@see open()} / db_for($integration). Kept for BC.
     */
    public function shared(string $integration): DatabaseInterface
    {
        return $this->open($integration);
    }

    /**
     * Pure builder: turn a connection spec into a Cycle DriverConfig.
     *
     * Supports MySQL (default) and PostgreSQL, normalizing the driver alias
     * (`postgres`/`postgresql` → pgsql). `readonlySchema` is always enabled so
     * the CMS never runs DDL/schema-sync against a foreign game database. Data
     * writes are allowed (modules often grant ranks, update points, etc.).
     *
     * @param array<string, mixed> $spec keys: driver, host, port, user, password, database, charset, options
     * @param bool $readonly refuse every write statement, not only schema changes
     */
    public static function buildDriverConfig(array $spec, string $dbname, bool $readonly = false): DriverConfig
    {
        return self::driverConfig($spec, $dbname, $readonly, ephemeral: false);
    }

    /** @param array<string, mixed> $spec */
    private static function driverConfig(array $spec, string $dbname, bool $readonly, bool $ephemeral): DriverConfig
    {
        $driver = strtolower((string) ( $spec['driver'] ?? 'mysql' ));
        $database = (string) ( $spec['database'] ?? $dbname );
        $host = (string) ( $spec['host'] ?? '127.0.0.1' );
        if ($database === '' || $host === '') {
            throw new InvalidArgumentException('Database connection needs a database name and a host.');
        }
        $port = (int) ( $spec['port'] ?? 0 );
        $user = (string) ( $spec['user'] ?? '' );
        $user = $user !== '' ? $user : null;
        $password = (string) ( $spec['password'] ?? '' );
        $password = $password !== '' ? $password : null;
        $options = is_array($spec['options'] ?? null) ? $spec['options'] : [];
        $charset = (string) ( $spec['charset'] ?? '' );
        $charset = preg_match('/^[a-z0-9_]{1,32}$/i', $charset) === 1 ? $charset : 'utf8mb4';

        if (in_array($driver, ['pgsql', 'postgres', 'postgresql'], true)) {
            return new PostgresDriverConfig(
                connection: new PostgresTcpConnectionConfig(
                    database: $database,
                    host: $host,
                    port: $port > 0 ? $port : 5432,
                    user: $user,
                    password: $password,
                    options: $options,
                ),
                reconnect: true,
                queryCache: true,
                readonlySchema: true,
                readonly: $readonly,
            );
        }

        $initKey = defined('PDO::MYSQL_ATTR_INIT_COMMAND') ? constant('PDO::MYSQL_ATTR_INIT_COMMAND') : null;
        if ($initKey !== null && !isset($options[$initKey])) {
            $options[$initKey] = 'SET NAMES ' . $charset;
        }

        return new MySQLDriverConfig(
            connection: new MySQLTcpConnectionConfig(
                database: $database,
                host: $host,
                port: $port > 0 ? $port : 3306,
                charset: $charset,
                user: $user,
                password: $password,
                options: $options,
            ),
            driver: $ephemeral ? EphemeralMySQLDriver::class : MySQLDriver::class,
            reconnect: true,
            queryCache: true,
            readonlySchema: true,
            readonly: $readonly,
        );
    }

    private function isValidMode(?DatabaseConnection $mode): bool
    {
        if ($mode === null || !$mode->server) {
            return false;
        }

        // Valid when self-contained (carries its own host) OR when the target
        // database is registered in config('database') (legacy wizard flow).
        return !empty($mode->getAdditional()['host']) || (bool) config("database.databases.{$mode->dbname}");
    }
}
