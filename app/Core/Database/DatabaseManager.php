<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

use Cycle\Database\Config\DatabaseConfig as CycleDatabaseConfig;
use Cycle\Database\DatabaseManager as CycleDatabaseManager;
use Exception;
use Flute\Core\App;
use Flute\Core\Database\Config\TcpConnectionConfigWithTimeout;

class DatabaseManager
{
    protected App $app;

    protected CycleDatabaseManager $dbal;

    protected static ?self $instance = null;

    /**
     * Avoid repeating the same stale-config warning on every DB manager setup.
     */
    protected static bool $persistentWarningLogged = false;

    /**
     * @throws Exception
     */
    public function __construct(App $app)
    {
        $this->app = $app;
        $this->configure();
    }

    /**
     * @throws Exception
     */
    public static function getInstance(?App $app = null): self
    {
        if (self::$instance === null) {
            if ($app === null) {
                $app = app();
            }
            self::$instance = new self($app);
        }

        return self::$instance;
    }

    public function getDbal(): CycleDatabaseManager
    {
        return $this->dbal;
    }

    public function database(string $name = 'default'): \Cycle\Database\DatabaseInterface
    {
        return $this->dbal->database($name);
    }

    /**
     * @throws Exception
     */
    protected function configure(): void
    {
        $this->dbal = new CycleDatabaseManager($this->currentConfig());

        if ((bool) config('app.db_persistent', false)) {
            $this->resetReusedSession();
        }
    }

    /**
     * @throws Exception
     */
    private function currentConfig(): CycleDatabaseConfig
    {
        $databaseConfig = config('database');
        $this->applyPersistence($databaseConfig, (bool) config('app.db_persistent', false));
        $this->applyConnectTimeouts($databaseConfig);

        return new CycleDatabaseConfig($databaseConfig);
    }

    /**
     * A persistent connection carries the previous request's named locks and session variables; release them here.
     */
    protected function resetReusedSession(): void
    {
        try {
            $database = $this->dbal->database();
            // Both statements are MySQL and MariaDB only.
            if (!$database->getDriver() instanceof \Cycle\Database\Driver\MySQL\MySQLDriver) {
                return;
            }

            $database->execute('SET SESSION innodb_lock_wait_timeout = DEFAULT');
            $database->execute('DO RELEASE_ALL_LOCKS()');
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs('database')->warning('Persistent connection was not reset: ' . $e->getMessage());
            }
        }
    }

    /**
     * app.db_persistent (off by default): persistent connections hold MySQL slots on shared FPM hosting; they save the connect on a VPS.
     */
    protected function applyPersistence(array &$config, bool $persistent): void
    {
        $defaultDatabase = $config['default'] ?? 'default';
        $databaseConfig = $config['databases'][$defaultDatabase] ?? null;

        if (!is_array($databaseConfig)) {
            return;
        }

        $connectionName =
            $databaseConfig['connection'] ?? $databaseConfig['write'] ?? $databaseConfig['driver'] ?? null;

        if (!is_string($connectionName) || !isset($config['connections'][$connectionName])) {
            return;
        }

        $driverConfig = $config['connections'][$connectionName];
        $connection =
            $driverConfig instanceof \Cycle\Database\Config\DriverConfig
            && $driverConfig->connection instanceof \Cycle\Database\Config\PDOConnectionConfig
                ? $driverConfig->connection
                : null;

        if (is_array($driverConfig)) {
            $connection = &$driverConfig;
        }

        if ($connection === null) {
            return;
        }

        $options = is_array($connection) ? $connection['options'] ?? null : $connection->options;

        $was = is_array($options) && ( $options[\PDO::ATTR_PERSISTENT] ?? false ) === true;
        if ($was === $persistent) {
            return;
        }

        if (is_array($connection)) {
            $connection['options'][\PDO::ATTR_PERSISTENT] = $persistent;
            $config['connections'][$connectionName] = $connection;
        } else {
            $connection->options[\PDO::ATTR_PERSISTENT] = $persistent;
        }

        if (!$persistent && function_exists('logs') && !self::$persistentWarningLogged) {
            logs('database')->warning(
                "Disabled persistent PDO for primary database connection '{$connectionName}' to avoid MySQL 1040.",
            );
            self::$persistentWarningLogged = true;
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function applyConnectTimeouts(array &$config): void
    {
        $timeout = max(1, (int) ( $config['connect_timeout'] ?? 5 ));
        $fromEnv = getenv('DB_CONNECT_TIMEOUT');

        if ($fromEnv !== false && $fromEnv !== '') {
            $timeout = max(1, (int) $fromEnv);
        }

        foreach ($config['connections'] ?? [] as &$driverConfig) {
            if (!is_object($driverConfig) || !isset($driverConfig->connection)) {
                continue;
            }

            $connection = $driverConfig->connection;

            if (
                $connection instanceof \Cycle\Database\Config\MySQL\TcpConnectionConfig
                && !$connection instanceof TcpConnectionConfigWithTimeout
            ) {
                $driverConfig->connection = new TcpConnectionConfigWithTimeout($connection, $timeout);
            }
        }

        unset($driverConfig);
    }
}
