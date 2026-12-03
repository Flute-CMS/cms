<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Migrations\Exception\MigrationException;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FailedMigrationBatchUndoTest extends IntegrationTestCase
{
    public function test_a_batch_that_fails_midway_undoes_what_it_applied_so_a_retry_runs_clean(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $table = "phpunit_undo_{$suffix}";
        $dir = path("storage/app/tmp/phpunit_undo_{$suffix}");
        mkdir($dir, 0o775, true);

        $this->write(
            $dir,
            "20260101.000001_0_create_{$suffix}",
            "Create{$suffix}",
            "\$this->table('{$table}')->addColumn('id', 'primary')->create();",
            "\$this->table('{$table}')->drop();",
        );
        $this->write($dir, "20260101.000002_0_fill_{$suffix}", "Fill{$suffix}", '', '');
        $this->write(
            $dir,
            "20260101.000003_0_broken_{$suffix}",
            "Broken{$suffix}",
            "if (!is_file('{$dir}/fixed')) { throw new \\RuntimeException('broken up()'); }",
            '',
        );

        try {
            try {
                $db->runMigrations($dir);
                self::fail('The broken migration must fail the batch.');
            } catch (MigrationException $e) {
                self::assertStringContainsString('broken up()', $e->getMessage());
            }

            self::assertFalse($this->tableExists($table));
            self::assertSame(["create_{$suffix}", "broken_{$suffix}"], $db->getPendingMigrations($dir));

            touch($dir . '/fixed');
            self::assertSame(["create_{$suffix}", "broken_{$suffix}"], $db->runMigrations($dir));
            self::assertTrue($this->tableExists($table));
        } finally {
            db()->query('DROP TABLE IF EXISTS `' . db()->getPrefix() . $table . '`');
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    private function write(string $dir, string $file, string $class, string $up, string $down): void
    {
        file_put_contents($dir . '/' . $file . '.php', <<<PHP
            <?php

            use Cycle\\Migrations\\Migration;

            class {$class} extends Migration
            {
                public function up(): void
                {
                    {$up}
                }

                public function down(): void
                {
                    {$down}
                }
            }
            PHP);
    }

    private function tableExists(string $table): bool
    {
        return db()->query("SHOW TABLES LIKE '%{$table}%'")->fetchAll() !== [];
    }
}
