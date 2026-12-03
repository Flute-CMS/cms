<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use PDO;

/**
 * Builds Cycle\Database driver configuration objects for the installer
 * database step. Pure helper: no side effects, no persistence.
 */
class DatabaseConfigFactory
{
    public function makeConnection(
        string $driver,
        string $host,
        string $port,
        string $database,
        string $username,
        string $password,
    ): mixed {
        if ($driver === 'mysql') {
            return $this->makeMysql($host, $port, $database, $username, $password);
        }

        if ($driver === 'pgsql') {
            return $this->makePostgres($host, $port, $database, $username, $password);
        }

        return null;
    }

    protected function makeMysql(
        string $host,
        string $port,
        string $database,
        string $username,
        string $password,
    ): mixed {
        return \Cycle\Database\Config\MySQLDriverConfig::__set_state([
            'options' => [
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ],
            'defaultOptions' => [
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ],
            'connection' => \Cycle\Database\Config\MySQL\TcpConnectionConfig::__set_state([
                'nonPrintableOptions' => [
                    0 => 'password',
                    1 => 'PWD',
                ],
                'user' => $username,
                'password' => $password,
                'options' => [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_CASE => PDO::CASE_NATURAL,
                    PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
                    PDO::ATTR_PERSISTENT => false,
                    PDO::ATTR_TIMEOUT => 5,
                ],
                'port' => (int) $port,
                'database' => $database,
                'host' => $host,
                'charset' => 'utf8mb4',
            ]),
            'driver' => 'Cycle\\Database\\Driver\\MySQL\\MySQLDriver',
            'reconnect' => true,
            'timezone' => 'UTC',
            'queryCache' => true,
            'readonlySchema' => false,
            'readonly' => false,
        ]);
    }

    protected function makePostgres(
        string $host,
        string $port,
        string $database,
        string $username,
        string $password,
    ): mixed {
        return \Cycle\Database\Config\PostgresDriverConfig::__set_state([
            'options' => [
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ],
            'defaultOptions' => [
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ],
            'connection' => \Cycle\Database\Config\Postgres\TcpConnectionConfig::__set_state([
                'nonPrintableOptions' => [
                    0 => 'password',
                    1 => 'PWD',
                ],
                'user' => $username,
                'password' => $password,
                'options' => [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_CASE => PDO::CASE_NATURAL,
                ],
                'port' => (int) $port,
                'database' => $database,
                'host' => $host,
                'schema' => 'public',
            ]),
            'driver' => 'Cycle\\Database\\Driver\\Postgres\\PostgresDriver',
            'reconnect' => true,
            'timezone' => 'UTC',
            'queryCache' => true,
            'readonlySchema' => false,
            'readonly' => false,
        ]);
    }
}
