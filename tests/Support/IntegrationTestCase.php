<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\App;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Throwable;

/**
 * Children must keep #[RunTestsInSeparateProcesses] + #[PreserveGlobalState(false)]:
 * bootApp() loads the entire application (helpers, container, ORM) into the
 * current process, so every test needs a fresh one.
 */
abstract class IntegrationTestCase extends FluteTestCase
{
    private ?PDO $fixtureConnection = null;

    /** null when the table cannot be read. */
    private ?int $queueMark = null;

    /** @var array<string, int> highest id of each owned table before the test */
    private array $rowMarks = [];

    /** @var list<array{string, string, int, mixed}> table, column, id, own value of each row {@see setAside()} moved */
    private array $aside = [];

    /**
     * Tables the test adds rows to. The worker database is a copy of a live site, so only the rows
     * above the mark taken before the test are the test's own: those are counted and removed, the rest is left alone.
     *
     * @return list<string>
     */
    protected static function ownedTables(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Each test is its own unit of work, as a request is.
        \Flute\Core\Support\RequestMemo::flush();

        $this->ensureDatabaseReachable();
    }

    /**
     * Jobs the test queued — directly or through any subscriber the boot registered — are removed after it:
     * the worker database outlives the test, and a later drain would run them against rows long gone.
     * Hooks, not setUp/tearDown, so a test that overrides those without calling parent is covered too.
     */
    #[Before]
    protected function markQueue(): void
    {
        try {
            $this->queueMark = (int) $this
                ->fixturePdo()
                ->query('SELECT COALESCE(MAX(id), 0) FROM ' . self::queueTable())
                ->fetchColumn();
        } catch (Throwable) {
            $this->queueMark = null;
        }
    }

    #[After]
    protected function dropQueuedJobs(): void
    {
        if ($this->queueMark === null) {
            return;
        }

        try {
            $this
                ->fixturePdo()
                ->prepare('DELETE FROM ' . self::queueTable() . ' WHERE id > ?')
                ->execute([$this->queueMark]);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the test already failed for the reason that matters.
        }
    }

    #[Before]
    protected function markOwnedRows(): void
    {
        $this->rowMarks = [];
        // Accounts and roles are what nearly every test adds; left behind, they pile up in a copy that outlives the run.
        foreach (array_unique(['users', 'roles', ...static::ownedTables()]) as $table) {
            try {
                $this->rowMarks[$table] = (int) $this
                    ->fixturePdo()
                    ->query('SELECT COALESCE(MAX(id), 0) FROM ' . self::table($table))
                    ->fetchColumn();
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the table of a module that is not installed: nothing to own.
            }
        }
    }

    #[After]
    protected function dropOwnedRows(): void
    {
        foreach ($this->rowMarks as $table => $mark) {
            try {
                $this
                    ->fixturePdo()
                    ->prepare('DELETE FROM ' . self::table($table) . ' WHERE id > ?')
                    ->execute([$mark]);
            } catch (Throwable $e) {
                fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
            }
        }
        $this->rowMarks = [];
    }

    /**
     * Code that reads a whole table (a sweep, a queue's count) meets only the test's rows: the site's own rows of an
     * owned table matching `$where` get `$column = $to` for the test and their own value back after it.
     *
     * @param array<string, mixed> $where
     */
    protected function setAside(string $table, array $where, string $column, string|int|bool $to): void
    {
        $rows = db()
            ->select('id', $column)
            ->from($table)
            ->where($where)
            ->where('id', '<=', $this->rowMark($table))
            ->fetchAll();
        if ($rows === []) {
            return;
        }
        foreach ($rows as $row) {
            $this->aside[] = [$table, $column, (int) $row['id'], $row[$column]];
        }
        db()
            ->update($table, [$column => $to])
            ->where('id', 'IN', new Parameter(array_column($rows, 'id')))
            ->run();
    }

    #[After]
    protected function restoreAside(): void
    {
        foreach ($this->aside as [$table, $column, $id, $value]) {
            try {
                $this
                    ->fixturePdo()
                    ->prepare('UPDATE ' . self::table($table) . " SET `{$column}` = ? WHERE id = ?")
                    ->execute([$value, $id]);
            } catch (Throwable $e) {
                fwrite(STDERR, 'restore: ' . $e->getMessage() . PHP_EOL);
            }
        }
        $this->aside = [];
    }

    /** The highest id an owned table had before the test: rows above it are the test's own. */
    protected function rowMark(string $table): int
    {
        return $this->rowMarks[$table] ?? throw new \LogicException("{$table} is not in ownedTables().");
    }

    /** The rows of an owned table that the test added, for counting and reading only its own. */
    protected function ownRows(string $table, string ...$columns): \Cycle\Database\Query\SelectQuery
    {
        return db()->select(...$columns)->from($table)->where('id', '>', $this->rowMark($table));
    }

    /**
     * A REGEXP for `"key": number` inside a JSON column, for `->where($column, 'REGEXP', …)`: MySQL hands such a column
     * back re-spaced and with its keys reordered, so a LIKE on the stored spelling finds nothing there.
     */
    protected static function jsonNumber(string $key, int $value): string
    {
        return '"' . $key . '": ?' . $value . '[,}]';
    }

    protected function bootApp(string $uri = '/', string $method = 'GET'): App
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['HTTP_HOST'] = 'localhost';

        if (!defined('FLUTE_START')) {
            define('FLUTE_START', microtime(true));
        }

        /** @var App $app */
        $app = require self::projectPath('bootstrap/app.php');

        return $app;
    }

    /** Fails in CI rather than skips: CI must never report green while silently skipping the whole suite. */
    protected function ensureDatabaseReachable(): void
    {
        $host = self::testEnv('DB_HOST', 'db');
        $port = (int) self::testEnv('DB_PORT', '3306');

        try {
            $this->fixturePdo();
        } catch (Throwable $e) {
            $message = sprintf(
                "MySQL is unreachable at %s:%d (%s). Run the integration suite inside the flute-app container:\n"
                . "docker exec -e APP_ENV=test -e FLUTE_TESTING=1 flute-app sh -lc 'cd /var/www/html && vendor/bin/phpunit --testsuite integration'",
                $host,
                $port,
                $e->getMessage(),
            );

            if (self::testEnv('CI') !== '') {
                self::fail($message);
            }

            self::markTestSkipped($message);
        }
    }

    private function fixturePdo(): PDO
    {
        return $this->fixtureConnection ??= new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s',
                self::testEnv('DB_HOST', 'db'),
                (int) self::testEnv('DB_PORT', '3306'),
                self::testEnv('DB_DATABASE', 'flute'),
            ),
            self::testEnv('DB_USERNAME', 'flute'),
            self::testEnv('DB_PASSWORD', ''),
            [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private static function queueTable(): string
    {
        return self::table('queue_jobs');
    }

    private static function table(string $name): string
    {
        $config = require self::projectPath('config/database.php');

        return '`' . ( $config['databases']['default']['prefix'] ?? '' ) . $name . '`';
    }

    protected static function testEnv(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }
}
