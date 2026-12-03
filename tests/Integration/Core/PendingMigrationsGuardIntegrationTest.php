<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The boot guard reports unapplied migration files (not schema drift): the list clears once they are applied.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PendingMigrationsGuardIntegrationTest extends IntegrationTestCase
{
    public function test_pending_migrations_listed_then_cleared_after_run(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $table = "phpunit_guard_{$suffix}";
        $migDir = path("storage/app/tmp/phpunit_guard_migrations_{$suffix}");
        mkdir($migDir, 0o775, true);

        $migName = "phpunit_guard_{$suffix}";
        file_put_contents(
            $migDir . "/20260613.000000_0_{$migName}.php",
            $this->migrationClass("PhpunitGuard{$suffix}", $table),
        );

        try {
            $pending = $db->getPendingMigrations($migDir);
            self::assertContains($migName, $pending, 'Unapplied migration FILE must be reported as pending');

            // Apply it -> guard clears (no more pending entries for our file).
            cache()->set(CacheKeys::pendingMigrations(), ['fp' => 'x', 'pending' => [$migName]], 3600);
            $db->runMigrations($migDir);
            self::assertTrue($this->tableExists($table), 'Guarded migration must actually apply');
            self::assertNull(
                cache()->get(CacheKeys::pendingMigrations()),
                'Running migrations must drop the boot guard cache',
            );

            $afterRun = $db->getPendingMigrations($migDir);
            self::assertNotContains($migName, $afterRun, 'Applied migration must no longer be pending');
        } finally {
            try {
                $db->rollbackMigrations($migDir);
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // best-effort cleanup
            }

            $this->dropTable($table);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            array_map('unlink', glob($migDir . '/*.php') ?: []);
            @rmdir($migDir);
        }
    }

    public function test_no_files_means_no_pending(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $emptyDir = path("storage/app/tmp/phpunit_guard_empty_{$suffix}");
        mkdir($emptyDir, 0o775, true);

        try {
            // Default-safety: an empty migrations dir (the real-world default install
            // state) yields zero pending entries, so the boot guard is a no-op.
            self::assertSame([], $db->getPendingMigrations($emptyDir));
        } finally {
            @rmdir($emptyDir);
        }
    }

    private function migrationClass(string $class, string $table): string
    {
        return <<<PHP
            <?php

            declare(strict_types = 1);

            use Cycle\\Migrations\\Migration;

            class {$class} extends Migration
            {
                public function up(): void
                {
                    \$this->table('{$table}')->addColumn('id', 'primary')->create();
                }

                public function down(): void
                {
                    \$this->table('{$table}')->drop();
                }
            }
            PHP;
    }

    private function tableExists(string $table): bool
    {
        return db()->query("SHOW TABLES LIKE '%{$table}%'")->fetchAll() !== [];
    }

    private function dropTable(string $table): void
    {
        foreach (db()->query("SHOW TABLES LIKE '%{$table}%'")->fetchAll() as $row) {
            $name = is_array($row) ? (string) reset($row) : '';
            if ($name !== '') {
                db()->query("DROP TABLE IF EXISTS `{$name}`");
            }
        }
    }
}
