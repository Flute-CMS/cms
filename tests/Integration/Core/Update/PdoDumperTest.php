<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Update;

use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySqlTcp;
use Cycle\Database\Config\MySQLDriverConfig;
use Flute\Core\Storage\Backup\BackupExclusions;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Core\Storage\Backup\DumpCursor;
use Flute\Core\Storage\Backup\PdoDumper;
use Flute\Tests\Support\FluteTestCase;
use PDO;

final class PdoDumperTest extends FluteTestCase
{
    /** @var list<callable(): void> */
    private array $cleanup = [];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-pdo-dump-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $drop) {
            $drop();
        }
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function test_chunked_dump_restores_identical_rows(): void
    {
        [$source] = $this->mysql();
        $this->seedShop($source, 2500);
        $source->exec('CREATE TABLE pairs (a INT NOT NULL, b INT NOT NULL, PRIMARY KEY (a, b))');
        $source->exec('INSERT INTO pairs VALUES (1, 1), (1, 2), (2, 1)');
        $source->exec('CREATE TABLE notes (slug VARCHAR(40) PRIMARY KEY, body TEXT NULL, raw BLOB NULL)');
        $insert = $source->prepare('INSERT INTO notes VALUES (?, ?, ?)');
        foreach (['a' => "it's;\nDROP TABLE x;", 'b' => 'Привет, мир', 'c' => null] as $slug => $body) {
            $insert->execute([$slug, $body, $slug === 'c' ? null : random_bytes(64)]);
        }

        $dumper = new PdoDumper($source);
        $cursor = $dumper->start($this->dir . '/dump.sql.gz');
        $steps = 0;
        while (!$cursor->done) {
            $cursor = DumpCursor::fromArray($dumper->step($cursor, microtime(true))->toArray());
            file_put_contents($cursor->file, 'half-written chunk of a killed step', FILE_APPEND);
            $steps++;
        }

        self::assertGreaterThan(4, $steps, 'one chunk per step with a deadline already passed');
        [$restored] = $this->mysql();
        $this->restore($restored, $cursor->file);
        foreach (['orders', 'order_items', 'pairs', 'notes'] as $table) {
            self::assertSame($this->checksum($source, $table), $this->checksum($restored, $table), $table);
        }
    }

    public function test_quoting_ignores_the_session_modes(): void
    {
        [$source] = $this->mysql();
        $source->exec("SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES'");
        $source->exec('CREATE TABLE notes (id INT PRIMARY KEY, body TEXT NOT NULL)');
        $source
            ->prepare('INSERT INTO notes VALUES (0, ?), (1, ?)')
            ->execute(["a\\', 1); DROP TABLE notes; -- ", '"\\n']);

        ( new PdoDumper($source) )->dumpConsistent($this->dir . '/dump.sql');

        [$restored] = $this->mysql();
        $restored->exec("SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES'");
        $this->restore($restored, $this->dir . '/dump.sql');
        self::assertSame($this->checksum($source, 'notes'), $this->checksum($restored, 'notes'));
        self::assertSame(
            [0, 1],
            $restored->query('SELECT id FROM notes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
            'id 0 stays 0',
        );
    }

    public function test_large_rows_are_dumped_in_smaller_chunks(): void
    {
        [$source] = $this->mysql();
        $source->exec('CREATE TABLE runs (id INT AUTO_INCREMENT PRIMARY KEY, body LONGTEXT NOT NULL) ENGINE=InnoDB');
        $insert = $source->prepare('INSERT INTO runs (body) VALUES (?)');
        for ($i = 0; $i < 40; $i++) {
            $insert->execute([str_repeat(chr(97 + ( $i % 26 )), 1 << 20)]);
        }
        $source->query('ANALYZE TABLE runs')->fetchAll();
        $dumper = new PdoDumper($source);

        $cursor = $dumper->step($dumper->start($this->dir . '/dump.sql'), microtime(true));

        self::assertFalse($cursor->done);
        self::assertLessThan(40, (int) $cursor->lastKey, 'one chunk holds about 8 MB, not 1000 rows of 1 MB');
        while (!$cursor->done) {
            $cursor = $dumper->step($cursor, microtime(true));
        }
        [$restored] = $this->mysql();
        $this->restore($restored, $cursor->file);
        self::assertSame($this->checksum($source, 'runs'), $this->checksum($restored, 'runs'));
    }

    public function test_keyset_survives_deletes_between_chunks(): void
    {
        [$source] = $this->mysql();
        $this->seedShop($source, 3000, items: 0);
        $dumper = new PdoDumper($source, new BackupExclusions(['order_items']));

        $cursor = $dumper->step($dumper->start($this->dir . '/dump.sql'), microtime(true));
        $source->exec('DELETE FROM orders WHERE id <= 500 OR id BETWEEN 2500 AND 2600');
        while (!$cursor->done) {
            $cursor = $dumper->step($cursor, microtime(true));
        }

        [$restored] = $this->mysql();
        $this->restore($restored, $cursor->file);
        $left = $source->query('SELECT id FROM orders')->fetchAll(PDO::FETCH_COLUMN);
        $dumped = $restored->query('SELECT id FROM orders')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([], array_diff($left, $dumped), 'no row still on the site is missing from the dump');
        self::assertCount(3000 - 101, $dumped, 'the first chunk keeps rows deleted after it, nothing twice');
    }

    public function test_consistent_dump_has_no_orphans_under_writes(): void
    {
        [$source, $dsn] = $this->mysql();
        $this->seedShop($source, 20_000);
        $writer = proc_open(
            [\PHP_BINARY, self::projectPath('tests/Fixtures/dump-writer.php'), $dsn, '4'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['DUMP_WRITER_USER' => $this->user(), 'DUMP_WRITER_PASSWORD' => $this->password()],
        );
        self::assertIsResource($writer);
        self::assertSame("writing\n", fgets($pipes[2]));

        ( new PdoDumper($source) )->dumpConsistent($this->dir . '/dump.sql');
        $writes = (int) stream_get_contents($pipes[1]);
        proc_close($writer);

        self::assertGreaterThan(0, $writes);
        [$restored] = $this->mysql();
        $this->restore($restored, $this->dir . '/dump.sql');
        self::assertSame(
            0,
            (int) $restored
                ->query('SELECT COUNT(*) FROM order_items i LEFT JOIN orders o ON o.id = i.order_id WHERE o.id IS NULL')
                ->fetchColumn(),
        );
        self::assertSame(
            0,
            (int) $restored
                ->query(
                    'SELECT COUNT(*) FROM orders o WHERE NOT EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id)',
                )
                ->fetchColumn(),
        );
    }

    public function test_excluded_table_is_absent(): void
    {
        [$source] = $this->mysql();
        $this->seedShop($source, 10);
        $source->exec('CREATE TABLE example_logs (id INT AUTO_INCREMENT PRIMARY KEY, line TEXT)');
        $source->exec("INSERT INTO example_logs (line) VALUES ('noise')");

        ( new PdoDumper($source, new BackupExclusions(['example_logs'])) )->dumpConsistent($this->dir . '/dump.sql');

        $sql = (string) file_get_contents($this->dir . '/dump.sql');
        self::assertStringNotContainsString('example_logs', $sql);
        self::assertStringContainsString('CREATE TABLE `orders`', $sql);
    }

    public function test_forecast_flags_big_unkeyed_table(): void
    {
        [$source] = $this->mysql();
        $this->seedShop($source, 2000);
        $dumper = new PdoDumper($source);
        self::assertFalse($dumper->forecast(0.000001)['unkeyed_too_big'], 'keyed tables go in chunks of any size');

        $source->exec('CREATE TABLE stats (day INT NOT NULL, hits INT NOT NULL)');
        $source->exec('INSERT INTO stats SELECT id, total FROM orders');
        $source->query('ANALYZE TABLE orders, order_items, stats')->fetchAll();

        $forecast = $dumper->forecast(0.000001);
        self::assertTrue($forecast['unkeyed_too_big']);
        self::assertGreaterThan(0, $forecast['bytes']);
        self::assertFalse($dumper->forecast(3600)['unkeyed_too_big']);
    }

    public function test_dumper_falls_back_to_pdo_without_proc_open(): void
    {
        [$source, , $name] = $this->mysql();
        $this->seedShop($source, 50);
        $script = $this->dir . '/fallback.php';
        file_put_contents($script, sprintf(
            '<?php require %s; (new %s(new %s(new %s(%s, %s, %d, "utf8mb4", %s, getenv("DUMP_WRITER_PASSWORD")))))->dumpTo(%s);',
            var_export(self::projectPath('vendor/autoload.php'), true),
            DatabaseDumper::class,
            MySQLDriverConfig::class,
            MySqlTcp::class,
            var_export($name, true),
            var_export($this->host(), true),
            $this->port(),
            var_export($this->user(), true),
            var_export($this->dir . '/fallback.sql', true),
        ));

        exec(
            sprintf(
                'DUMP_WRITER_PASSWORD=%s %s -d disable_functions=proc_open %s 2>&1',
                escapeshellarg($this->password()),
                escapeshellarg(\PHP_BINARY),
                escapeshellarg($script),
            ),
            $output,
            $code,
        );

        self::assertSame(0, $code, implode("\n", $output));
        [$restored] = $this->mysql();
        $this->restore($restored, $this->dir . '/fallback.sql');
        self::assertSame($this->checksum($source, 'orders'), $this->checksum($restored, 'orders'));
    }

    public function test_postgres_chunked_dump_restores_identical_rows(): void
    {
        $source = $this->postgres();
        $source->exec('CREATE TABLE orders (id SERIAL PRIMARY KEY, total INT NOT NULL, note TEXT, raw BYTEA)');
        $source->exec('CREATE INDEX orders_total ON orders (total)');
        $source->exec('CREATE TABLE pairs (a INT NOT NULL, b INT NOT NULL, PRIMARY KEY (b, a))');
        $source->exec('INSERT INTO pairs VALUES (1, 1), (1, 2), (2, 1)');
        $insert = $source->prepare('INSERT INTO orders (total, note, raw) VALUES (?, ?, ?)');
        for ($i = 1; $i <= 1500; $i++) {
            $insert->bindValue(1, $i);
            $insert->bindValue(2, ( $i % 3 ) === 0 ? null : "it's;\nrow {$i} Привет");
            $insert->bindValue(3, random_bytes(16), PDO::PARAM_LOB);
            $insert->execute();
        }

        $dumper = new PdoDumper($source);
        $cursor = $dumper->start($this->dir . '/dump.sql.gz');
        while (!$cursor->done) {
            $cursor = $dumper->step($cursor, microtime(true));
        }

        $restored = $this->postgres();
        $restored->exec((string) file_get_contents('compress.zlib://' . $cursor->file));
        $hash = 'SELECT md5(string_agg(o::text, \',\' ORDER BY id)) FROM orders o';
        self::assertSame($source->query($hash)->fetchColumn(), $restored->query($hash)->fetchColumn());
        self::assertSame(
            'PRIMARY KEY (b, a)',
            $restored
                ->query(
                    "SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid = 'pairs'::regclass AND contype = 'p'",
                )
                ->fetchColumn(),
        );
        self::assertSame(3, (int) $restored->query('SELECT COUNT(*) FROM pairs')->fetchColumn());
        $restored->exec('INSERT INTO orders (total) VALUES (0)');
        self::assertSame(1501, (int) $restored->query('SELECT MAX(id) FROM orders')->fetchColumn());
    }

    /** @return array{PDO, string, string} a connection to a fresh scratch database, its DSN and name */
    private function mysql(): array
    {
        $password = self::env('TEST_MYSQL_ROOT_PASSWORD');
        if ($password === null) {
            self::markTestSkipped('TEST_MYSQL_ROOT_PASSWORD is not set: the dumper test needs scratch databases.');
        }

        $name = 'flute_dump_' . bin2hex(random_bytes(4));
        $server = sprintf('mysql:host=%s;port=%d', $this->host(), $this->port());
        $admin = new PDO($server, $this->user(), $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $admin->exec('CREATE DATABASE ' . $name . ' CHARACTER SET utf8mb4');
        $this->cleanup[] = static fn() => $admin->exec('DROP DATABASE IF EXISTS ' . $name);
        $dsn = $server . ';dbname=' . $name . ';charset=utf8mb4';

        return [new PDO($dsn, $this->user(), $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]), $dsn, $name];
    }

    private function postgres(): PDO
    {
        $port = (int) self::env('TEST_PGSQL_PORT');
        if ($port === 0) {
            self::markTestSkipped('TEST_PGSQL_PORT is not set.');
        }

        $server = sprintf('pgsql:host=%s;port=%d', self::env('TEST_PGSQL_HOST') ?? '127.0.0.1', $port);
        $user = self::env('TEST_PGSQL_USER') ?? 'postgres';
        $password = self::env('TEST_PGSQL_PASSWORD') ?? '';
        $name = 'flute_dump_' . bin2hex(random_bytes(4));
        $admin = new PDO($server . ';dbname=postgres', $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $admin->exec('CREATE DATABASE ' . $name);
        $this->cleanup[] = static fn() => $admin->exec('DROP DATABASE IF EXISTS ' . $name . ' WITH (FORCE)');

        return new PDO($server . ';dbname=' . $name, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function seedShop(PDO $db, int $orders, int $items = 3): void
    {
        $db->exec('CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, total INT NOT NULL) ENGINE=InnoDB');
        $db->exec(
            'CREATE TABLE order_items (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, KEY (order_id)) ENGINE=InnoDB',
        );
        $db->beginTransaction();
        foreach (array_chunk(range(1, $orders), 1000) as $ids) {
            $db->exec(
                'INSERT INTO orders (id, total) VALUES ('
                . implode('), (', array_map(static fn(int $id): string => $id . ', ' . ( $id * 7 ), $ids))
                . ')',
            );
            if ($items > 0) {
                $db->exec(
                    'INSERT INTO order_items (order_id) VALUES ('
                    . implode('), (', array_merge(...array_fill(0, $items, $ids)))
                    . ')',
                );
            }
        }
        $db->commit();
    }

    /** Statements end with `;` and a newline; MySQL quoting escapes newlines inside values. */
    private function restore(PDO $db, string $file): void
    {
        $sql = (string) file_get_contents(str_ends_with($file, '.gz') ? 'compress.zlib://' . $file : $file);
        foreach (explode(";\n", $sql) as $statement) {
            if (trim($statement) !== '') {
                $db->exec($statement);
            }
        }
    }

    private function checksum(PDO $db, string $table): string
    {
        $count = (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();

        return $count . ':' . (string) $db->query('CHECKSUM TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1];
    }

    private function host(): string
    {
        return self::env('DB_HOST') ?? '127.0.0.1';
    }

    private function port(): int
    {
        return (int) ( self::env('DB_PORT') ?? '3306' );
    }

    private function user(): string
    {
        return self::env('TEST_MYSQL_ROOT_USER') ?? 'root';
    }

    private function password(): string
    {
        return (string) self::env('TEST_MYSQL_ROOT_PASSWORD');
    }

    private static function env(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return $value === false || $value === null || $value === '' ? null : (string) $value;
    }
}
