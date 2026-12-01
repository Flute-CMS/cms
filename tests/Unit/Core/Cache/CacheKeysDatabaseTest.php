<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\Config\Postgres\DsnConnectionConfig;
use Cycle\Database\Config\PostgresDriverConfig;
use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\Driver\MySQL\MySQLDriver;
use Flute\Core\Cache\CacheKeys;
use Flute\Tests\Support\FluteTestCase;

final class CacheKeysDatabaseTest extends FluteTestCase
{
    public function test_each_part_of_the_connection_identity_changes_the_key(): void
    {
        $base = CacheKeys::databaseOf(self::mysql());

        self::assertSame($base, CacheKeys::databaseOf(self::mysql()));
        self::assertNotSame($base, CacheKeys::databaseOf(self::mysql(host: 'db2')));
        self::assertNotSame($base, CacheKeys::databaseOf(self::mysql(port: 3307)));
        self::assertNotSame($base, CacheKeys::databaseOf(self::mysql(name: 'flute_test')));
        self::assertNotSame($base, CacheKeys::databaseOf(self::mysql(prefix: 'other_')));
        self::assertNotSame($base, CacheKeys::databaseOf([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'default', 'prefix' => 'flute_']],
            'connections' => ['default' => new SQLiteDriverConfig(new FileConnectionConfig('flute'))],
        ]));
    }

    public function test_credentials_never_change_the_key(): void
    {
        self::assertSame(
            CacheKeys::databaseOf(self::mysql()),
            CacheKeys::databaseOf(self::mysql(user: 'root', password: 'other')),
        );

        $postgres = static fn(string $dsn): array => [
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'pg', 'prefix' => '']],
            'connections' => ['pg' => new PostgresDriverConfig(new DsnConnectionConfig($dsn))],
        ];
        self::assertSame(
            CacheKeys::databaseOf($postgres('pgsql:host=a;port=5432;dbname=site;user=u1;password=p1')),
            CacheKeys::databaseOf($postgres('pgsql:host=a;port=5432;dbname=site;user=u2;password=p2')),
        );
        self::assertNotSame(
            CacheKeys::databaseOf($postgres('pgsql:host=a;port=5432;dbname=site')),
            CacheKeys::databaseOf($postgres('pgsql:host=b;port=5432;dbname=site')),
        );
    }

    public function test_the_shared_keys_carry_the_identity_and_a_broken_config_does_not_throw(): void
    {
        self::assertStringEndsWith(CacheKeys::database(), CacheKeys::modulesAllDb());
        self::assertStringEndsWith(CacheKeys::database(), CacheKeys::pendingMigrations());
        self::assertSame(CacheKeys::databaseOf([]), CacheKeys::databaseOf(['connections' => ['default' => 'junk']]));
    }

    /** @return array<string, mixed> */
    private static function mysql(
        string $host = 'db',
        int $port = 3306,
        string $name = 'flute',
        string $prefix = 'flute_',
        string $user = 'flute',
        string $password = 'secret',
    ): array {
        return [
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'default', 'prefix' => $prefix]],
            'connections' => [
                'default' => new MySQLDriverConfig(
                    connection: new TcpConnectionConfig($name, $host, $port, user: $user, password: $password),
                    driver: MySQLDriver::class,
                ),
            ],
        ];
    }
}
