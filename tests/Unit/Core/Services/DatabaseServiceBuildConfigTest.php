<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\Config\PostgresDriverConfig;
use Flute\Core\Services\DatabaseService;
use Flute\Tests\Support\FluteTestCase;

/**
 * Pure builder (no DB, no container), backing dbservice()->open() and db_for().
 */
final class DatabaseServiceBuildConfigTest extends FluteTestCase
{
    public function test_defaults_to_mysql_with_utf8mb4_and_port_3306(): void
    {
        $cfg = DatabaseService::buildDriverConfig([
            'host' => '10.0.0.5',
            'user' => 'root',
            'password' => 'secret',
        ], 'cs2_stats');

        self::assertInstanceOf(MySQLDriverConfig::class, $cfg);
        self::assertSame('cs2_stats', $cfg->connection->database); // fallback to dbname
        self::assertSame('10.0.0.5', $cfg->connection->host);
        self::assertSame(3306, $cfg->connection->port);
        self::assertSame('utf8mb4', $cfg->connection->charset);
        self::assertTrue($cfg->readonlySchema); // never DDL on a foreign DB
    }

    public function test_explicit_database_and_port_win(): void
    {
        $cfg = DatabaseService::buildDriverConfig([
            'host' => 'db.local',
            'port' => 3399,
            'database' => 'real_db',
        ], 'ignored_dbname');

        self::assertSame('real_db', $cfg->connection->database);
        self::assertSame(3399, $cfg->connection->port);
    }

    public function test_postgres_alias_is_normalized_with_default_port_5432(): void
    {
        foreach (['postgres', 'postgresql', 'pgsql'] as $alias) {
            $cfg = DatabaseService::buildDriverConfig([
                'driver' => $alias,
                'host' => 'pg.local',
            ], 'stats');

            self::assertInstanceOf(PostgresDriverConfig::class, $cfg, "alias: {$alias}");
            self::assertSame(5432, $cfg->connection->port);
            self::assertTrue($cfg->readonlySchema);
        }
    }

    public function test_readonly_and_charset_are_opt_in(): void
    {
        $default = DatabaseService::buildDriverConfig(['host' => 'db'], 'x');
        self::assertFalse($default->readonly);

        $cfg = DatabaseService::buildDriverConfig(['host' => 'db', 'charset' => 'cp1251'], 'x', true);
        self::assertTrue($cfg->readonly);
        self::assertInstanceOf(TcpConnectionConfig::class, $cfg->connection);
        self::assertSame('cp1251', $cfg->connection->charset);

        $hostile = DatabaseService::buildDriverConfig(['host' => 'db', 'charset' => 'utf8; DROP TABLE users'], 'x');
        self::assertInstanceOf(TcpConnectionConfig::class, $hostile->connection);
        self::assertSame('utf8mb4', $hostile->connection->charset);
    }
}
