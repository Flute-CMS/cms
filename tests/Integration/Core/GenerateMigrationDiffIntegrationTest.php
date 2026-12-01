<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * generate:migration emits a real schema diff (up/down) from entity attributes against the live database.
 */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GenerateMigrationDiffIntegrationTest extends IntegrationTestCase
{
    public function test_real_diff_then_no_diff(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $table = "phpunit_diff_{$suffix}";
        $class = "PhpunitDiffEntity{$suffix}";

        $entityDir = path("storage/app/tmp/phpunit_diff_entity_{$suffix}");
        $migDir = path("storage/app/tmp/phpunit_diff_migrations_{$suffix}");
        mkdir($entityDir, 0o775, true);
        mkdir($migDir, 0o775, true);

        file_put_contents($entityDir . "/{$class}.php", $this->entityClass($class, $table));
        require $entityDir . "/{$class}.php";

        try {
            $created = $db->generateMigrationDiff($migDir, null, [$entityDir]);

            self::assertCount(1, $created, 'A real diff must produce exactly one migration file');
            $body = file_get_contents($created[0]);

            self::assertStringContainsString('public function up()', $body);
            self::assertStringContainsString('public function down()', $body);
            self::assertStringContainsString($table, $body);
            self::assertStringContainsString('->create()', $body, 'up() must CREATE the new table');
            self::assertStringContainsString('->drop()', $body, 'down() must revert by dropping the table');

            $db->runMigrations($migDir);
            self::assertTrue($this->tableExists($table), 'Generated migration must actually create the table');

            $before = glob($migDir . '/*.php') ?: [];
            $again = $db->generateMigrationDiff($migDir, null, [$entityDir]);

            self::assertSame([], $again, 'In-sync schema must produce NO migration (real diff, not a stub)');
            self::assertSame(
                count($before),
                count(glob($migDir . '/*.php') ?: []),
                'No new migration file may be written when schema is in sync',
            );
        } finally {
            try {
                $db->rollbackMigrations($migDir);
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // best-effort; dropTable below covers the rest
            }

            $this->dropTable($table);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            array_map('unlink', glob($migDir . '/*.php') ?: []);
            array_map('unlink', glob($entityDir . '/*.php') ?: []);
            @rmdir($migDir);
            @rmdir($entityDir);
        }
    }

    /** `--global` narrows the diff to what is not a module's: a table of the core must still get its migration. */
    public function test_the_scope_of_a_global_migration_keeps_the_tables_of_the_core(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $table = "phpunit_scope_{$suffix}";
        $entityDir = path("storage/app/tmp/phpunit_scope_entity_{$suffix}");
        $migDir = path("storage/app/tmp/phpunit_scope_migrations_{$suffix}");
        mkdir($entityDir, 0o775, true);
        mkdir($migDir, 0o775, true);
        file_put_contents(
            $entityDir . "/PhpunitScope{$suffix}.php",
            $this->entityClass("PhpunitScope{$suffix}", $table),
        );
        require $entityDir . "/PhpunitScope{$suffix}.php";

        try {
            $db->addDir($entityDir);
            $scope = \Flute\Core\Console\Command\GenerateMigrationCommand::coreDirs([
                path('app/Core'),
                ...$db->entityDirs(),
            ]);
            self::assertContains($entityDir, $scope);
            self::assertNotSame(
                [],
                array_filter($scope, static fn(string $dir): bool => str_contains($dir, 'Database/Entities')),
            );

            $body = implode("\n", array_map('file_get_contents', $db->generateMigrationDiff(
                $migDir,
                scopeDirs: $scope,
            )));
            self::assertStringContainsString($table, $body, 'a table outside app/Modules fell out of the global scope');
            self::assertStringNotContainsString("'shop_", $body, 'a module table got into the global migration');
        } finally {
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            exec('rm -rf ' . escapeshellarg($migDir) . ' ' . escapeshellarg($entityDir));
        }
    }

    /** The module is only a directory here: no row in `modules`, nothing booted. Its entities are still diffed. */
    public function test_the_command_writes_a_migration_for_a_module_that_is_not_installed(): void
    {
        $this->bootApp();

        $suffix = bin2hex(random_bytes(4));
        $key = 'Zzmig' . $suffix;
        $table = "phpunit_zzmig_{$suffix}";
        $root = path('app/Modules/' . $key);
        mkdir($root . '/database/Entities', 0o775, true);
        file_put_contents($root . '/database/Entities/ZzThing' . $suffix . '.php', $this->entityClass(
            'ZzThing' . $suffix,
            $table,
        ));
        require $root . '/database/Entities/ZzThing' . $suffix . '.php';
        $global = glob(path('storage/migrations') . '/*.php') ?: [];

        try {
            $application = new \Symfony\Component\Console\Application();
            $application->addCommand(new \Flute\Core\Console\Command\GenerateMigrationCommand());
            $tester = new \Symfony\Component\Console\Tester\CommandTester($application->find('generate:migration'));

            self::assertSame(0, $tester->execute(['--module' => $key]), $tester->getDisplay());

            $written = glob($root . '/database/migrations/*.php') ?: [];
            self::assertCount(1, $written, $tester->getDisplay());
            $body = (string) file_get_contents($written[0]);
            self::assertStringContainsString($table, $body);
            self::assertSame(
                1,
                substr_count($body, '->create()'),
                'only the module\'s own table, no drift of anybody else',
            );
            self::assertSame($global, glob(path('storage/migrations') . '/*.php') ?: []);
            self::assertFalse($this->tableExists($table), 'generating applies nothing');
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
        }
    }

    private function entityClass(string $class, string $table): string
    {
        return <<<PHP
            <?php

            use Cycle\\ActiveRecord\\ActiveRecord;
            use Cycle\\Annotated\\Annotation\\Column;
            use Cycle\\Annotated\\Annotation\\Entity;

            #[Entity(table: '{$table}')]
            class {$class} extends ActiveRecord
            {
                #[Column(type: 'primary')]
                public int \$id;

                #[Column(type: 'string')]
                public string \$title;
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
