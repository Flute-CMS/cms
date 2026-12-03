<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Regression guard: module install/uninstall must pass the module's migrations dir, or migrations never run and rollback walks the whole site's history. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleMigrationsScopeIntegrationTest extends IntegrationTestCase
{
    public function test_migrations_run_and_roll_back_scoped_to_their_directory(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $tableA = "phpunit_mig_a_{$suffix}";
        $tableB = "phpunit_mig_b_{$suffix}";
        $dirA = path("storage/app/tmp/phpunit_migrations_a_{$suffix}");
        $dirB = path("storage/app/tmp/phpunit_migrations_b_{$suffix}");

        mkdir($dirA, 0o775, true);
        mkdir($dirB, 0o775, true);
        file_put_contents(
            $dirA . "/20260612.000000_0_phpunit_scope_a_{$suffix}.php",
            $this->migrationClass("PhpunitScopeA{$suffix}", $tableA),
        );
        file_put_contents(
            $dirB . "/20260612.000000_0_phpunit_scope_b_{$suffix}.php",
            $this->migrationClass("PhpunitScopeB{$suffix}", $tableB),
        );

        try {
            $db->runMigrations($dirA);
            $db->runMigrations($dirB);

            self::assertTrue($this->tableExists($tableA), 'Module A migration must actually run (was a no-op)');
            self::assertTrue($this->tableExists($tableB), 'Module B migration must actually run (was a no-op)');

            $db->rollbackMigrations($dirA);

            self::assertFalse($this->tableExists($tableA), 'Rollback must undo module A migrations');
            self::assertTrue(
                $this->tableExists($tableB),
                'Rollback of module A must NOT touch other migrations (previously rolled back everything)',
            );
        } finally {
            try {
                $db->rollbackMigrations($dirB);
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // best-effort cleanup; dropTable below covers the rest
            }

            $this->dropTable($tableA);
            $this->dropTable($tableB);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE 'phpunit_scope_%'");
            array_map('unlink', glob($dirA . '/*.php') ?: []);
            array_map('unlink', glob($dirB . '/*.php') ?: []);
            @rmdir($dirA);
            @rmdir($dirB);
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
