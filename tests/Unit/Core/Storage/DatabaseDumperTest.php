<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySqlTcp;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig as PostgresTcp;
use Cycle\Database\Config\PostgresDriverConfig;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

final class DatabaseDumperTest extends FluteTestCase
{
    private string $bin;

    protected function setUp(): void
    {
        $this->bin = sys_get_temp_dir() . '/flute-dumper-' . bin2hex(random_bytes(6));
        mkdir($this->bin, 0o777, true);
    }

    public function test_credentials_come_from_the_configured_connection_and_the_password_stays_off_argv(): void
    {
        $this->tool('mysqldump', 'echo "mysqldump $*"');
        $this->tool('mariadb-dump', 'echo "mariadb-dump $* pwd=$MYSQL_PWD"');
        $driver = new MySQLDriverConfig(new MySqlTcp('site_db', 'db.internal', 3310, 'utf8mb4', 'site_user', 's3cret'));

        $dump = $this->dump($driver);

        self::assertStringStartsWith('mariadb-dump --single-transaction', $dump);
        self::assertStringContainsString('-hdb.internal -P3310 -usite_user site_db', $dump);
        self::assertStringContainsString('pwd=s3cret', $dump);
        self::assertSame(1, substr_count($dump, 's3cret'));
    }

    public function test_postgres_is_dumped_with_pg_dump(): void
    {
        $this->tool('pg_dump', 'echo "pg_dump $* pwd=$PGPASSWORD"');
        $driver = new PostgresDriverConfig(new PostgresTcp('site_db', 'pg.internal', 5433, 'site_user', 's3cret'));

        self::assertSame(
            "pg_dump --no-owner -h pg.internal -p 5433 -U site_user site_db pwd=s3cret\n",
            $this->dump($driver),
        );
    }

    public function test_a_failing_tool_reports_its_own_error(): void
    {
        $this->tool('mysqldump', 'echo "Authentication plugin cannot be loaded" >&2; exit 2');
        $driver = new MySQLDriverConfig(new MySqlTcp('site_db', 'h', 3306, null, 'u', 'p'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('mysqldump failed: Authentication plugin cannot be loaded');

        $this->dump($driver);
    }

    public function test_a_missing_tool_is_an_error_not_a_silent_skip(): void
    {
        $driver = new MySQLDriverConfig(new MySqlTcp('site_db', 'h', 3306, null, 'u', 'p'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('None of mariadb-dump, mysqldump is installed');

        $this->dump($driver);
    }

    private function dump(MySQLDriverConfig|PostgresDriverConfig $driver): string
    {
        $target = $this->bin . '/out.sql';
        $bin = $this->bin;
        $finder = new class($bin) extends ExecutableFinder {
            public function __construct(
                private string $dir,
            ) {
            }

            public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
            {
                return is_file($this->dir . '/' . $name) ? $this->dir . '/' . $name : $default;
            }
        };

        ( new DatabaseDumper($driver, $finder) )->dumpTo($target);

        return (string) file_get_contents($target);
    }

    private function tool(string $name, string $body): void
    {
        file_put_contents($this->bin . '/' . $name, "#!/bin/sh\n" . $body . "\n");
        chmod($this->bin . '/' . $name, 0o755);
    }
}
