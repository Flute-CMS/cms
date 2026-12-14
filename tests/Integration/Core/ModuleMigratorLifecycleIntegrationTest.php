<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Actions\ModuleUpdate;
use Flute\Core\ModulesManager\Events\ModuleUpdate as ModuleUpdateEvent;
use Flute\Core\ModulesManager\Exceptions\ModuleUpdateNotUndoneException;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/** Regression guard: a module's migration is recorded in its own directory, so uninstall rollback drops only its tables. */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleMigratorLifecycleIntegrationTest extends IntegrationTestCase
{
    public function test_apply_creates_scoped_migration_then_rollback_drops_tables(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $key = "Phpunitmod{$suffix}";
        $class = "PhpunitModEntity{$suffix}";
        $table = "phpunit_mod_{$suffix}";

        $moduleRoot = path("app/Modules/{$key}");
        $entityDir = "{$moduleRoot}/database/Entities";
        $migrationsDir = "{$moduleRoot}/database/migrations";

        mkdir($entityDir, 0o775, true);
        mkdir($migrationsDir, 0o775, true);
        file_put_contents($entityDir . "/{$class}.php", $this->entityClass($class, $table));
        require $entityDir . "/{$class}.php";

        $migrator = new ModuleMigrator($db);

        try {
            $migrator->apply($key);

            self::assertTrue($this->tableExists($table), 'apply() must create the module entity table');
            self::assertNotSame(
                [],
                glob($migrationsDir . '/*.php') ?: [],
                'The generated migration must be recorded in the MODULE directory, not globally',
            );

            $migrator->rollback($key);

            self::assertFalse(
                $this->tableExists($table),
                'rollback() (uninstall) must drop the module table it created',
            );
        } finally {
            try {
                $migrator->rollback($key);
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // best-effort; dropTable below covers the rest
            }

            $this->dropTable($table);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            $this->removeTree($moduleRoot);
        }
    }

    /**
     * The diff compiles the whole schema, but only the module's tables may change.
     */
    public function test_apply_leaves_drifted_core_table_untouched(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $key = "Phpunitmod{$suffix}";
        $class = "PhpunitModEntity{$suffix}";
        $table = "phpunit_mod_{$suffix}";
        $core = db()->getPrefix() . 'server_groups';

        $moduleRoot = path("app/Modules/{$key}");
        $entityDir = "{$moduleRoot}/database/Entities";
        $migrationsDir = "{$moduleRoot}/database/migrations";

        mkdir($entityDir, 0o775, true);
        mkdir($migrationsDir, 0o775, true);
        file_put_contents($entityDir . "/{$class}.php", $this->entityClass($class, $table));
        require $entityDir . "/{$class}.php";

        // Entity says string(255) nullable; make the live column drift from it.
        $original = $this->columnDefinition($core, 'color');
        db()->query("ALTER TABLE `{$core}` MODIFY `color` VARCHAR(17) NULL");
        $drifted = $this->createTable($core);

        $migrator = new ModuleMigrator($db);

        try {
            $migrator->apply($key);

            self::assertTrue($this->tableExists($table), 'apply() must create the module entity table');
            self::assertSame($drifted, $this->createTable($core), 'apply() must not ALTER a core table');

            foreach (glob($migrationsDir . '/*.php') ?: [] as $file) {
                self::assertStringNotContainsString('server_groups', (string) file_get_contents($file));
            }
        } finally {
            try {
                $migrator->rollback($key);
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // best-effort; dropTable below covers the rest
            }

            db()->query("ALTER TABLE `{$core}` MODIFY `color` {$original}");
            $this->dropTable($table);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            $this->removeTree($moduleRoot);
        }
    }

    /**
     * An update swaps the files inside the request that loaded the old entity classes: the diff then reads the old
     * columns and would write a migration that takes back what the release just changed.
     */
    public function test_an_update_keeps_what_its_shipped_migration_changed(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $key = "Phpunitmod{$suffix}";
        $class = "PhpunitModEntity{$suffix}";
        $table = "phpunit_mod_{$suffix}";

        $moduleRoot = path("app/Modules/{$key}");
        $entityDir = "{$moduleRoot}/database/Entities";
        $migrationsDir = "{$moduleRoot}/database/migrations";

        mkdir($entityDir, 0o775, true);
        mkdir($migrationsDir, 0o775, true);
        file_put_contents($entityDir . "/{$class}.php", $this->entityClass($class, $table));
        require $entityDir . "/{$class}.php";

        $migrator = new ModuleMigrator($db);

        try {
            $migrator->apply($key);
            $installed = glob($migrationsDir . '/*.php') ?: [];

            ModuleMigrator::carryMigrations($moduleRoot . '/../' . $key . '/', $moduleRoot . '/');
            file_put_contents(
                $entityDir . "/{$class}.php",
                str_replace("type: 'string'", "type: 'text'", $this->entityClass($class, $table)),
            );
            file_put_contents($migrationsDir . '/29990101.000000_0_0_default_widen_' . $suffix . '.php', <<<PHP
                <?php

                use Cycle\\Migrations\\Migration;

                class Widen{$suffix} extends Migration
                {
                    public function up(): void
                    {
                        \$this->table('{$table}')->alterColumn('title', 'text', ['nullable' => false])->update();
                    }

                    public function down(): void
                    {
                        \$this->table('{$table}')->alterColumn('title', 'string', ['nullable' => false])->update();
                    }
                }
                PHP);

            $migrator->apply($key);
            // The update action applies once more after the package step.
            $migrator->apply($key);

            self::assertStringContainsString('`title` text', $this->createTable(db()->getPrefix() . $table));
            self::assertCount(count($installed) + 1, glob($migrationsDir . '/*.php') ?: []);
        } finally {
            $this->dropTable($table);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            $this->removeTree($moduleRoot);
        }
    }

    public function test_rollback_applied_undoes_this_runs_migrations_by_name_not_the_newest(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);

        $suffix = bin2hex(random_bytes(4));
        $key = "Phpunitmod{$suffix}";
        $newer = "phpunit_newer_{$suffix}";
        $older = "phpunit_older_{$suffix}";
        $moduleRoot = path("app/Modules/{$key}");
        $migrationsDir = "{$moduleRoot}/database/migrations";
        mkdir($migrationsDir, 0o775, true);

        $migrator = new ModuleMigrator($db);

        try {
            $this->writeMigration($migrationsDir, "20300101.000000_0_create_{$newer}", "Newer{$suffix}", $newer);
            $migrator->apply($key);

            $this->writeMigration($migrationsDir, "20200101.000000_0_create_{$older}", "Older{$suffix}", $older);
            $applied = $migrator->apply($key);

            self::assertSame(["create_{$older}"], $applied);
            self::assertSame(["create_{$older}"], $migrator->rollbackApplied($key, $applied));
            self::assertFalse($this->tableExists($older));
            self::assertTrue($this->tableExists($newer));
            self::assertSame(["create_{$older}"], $db->getPendingMigrations($migrationsDir));
        } finally {
            $this->dropTable($newer);
            $this->dropTable($older);
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            $this->removeTree($moduleRoot);
        }
    }

    public function test_a_failed_update_rolls_back_its_schema_and_records_the_previous_version(): void
    {
        [$version, $tableLeft] = $this->failUpdate(emptyDown: false, expect: RuntimeException::class);

        self::assertFalse($tableLeft, 'the schema the failed update applied must be rolled back');
        self::assertSame('1.0', $version);
    }

    public function test_a_failed_update_whose_schema_has_no_undo_says_so(): void
    {
        [$version] = $this->failUpdate(emptyDown: true, expect: ModuleUpdateNotUndoneException::class);

        self::assertSame('1.0', $version);
    }

    public function test_a_migration_failing_after_one_without_undo_says_so(): void
    {
        [$version, $tableLeft] = $this->failUpdate(
            emptyDown: true,
            expect: ModuleUpdateNotUndoneException::class,
            brokenNext: true,
        );

        self::assertTrue($tableLeft);
        self::assertSame('1.0', $version);
    }

    /** MySQL commits the table the failing migration created before it threw: nothing proves the schema is back. */
    public function test_a_migration_failing_halfway_through_its_up_says_so(): void
    {
        [$version] = $this->failUpdate(emptyDown: false, expect: ModuleUpdateNotUndoneException::class, halfway: true);

        self::assertSame('1.0', $version);
    }

    /**
     * @param class-string<\Throwable> $expect
     * @return array{?string, bool} the recorded version and whether the module's table is still there
     */
    private function failUpdate(bool $emptyDown, string $expect, bool $brokenNext = false, bool $halfway = false): array
    {
        $this->bootApp();
        $suffix = bin2hex(random_bytes(4));
        $key = "Phpunitmod{$suffix}";
        $table = "phpunit_upd_{$suffix}";
        $moduleRoot = path("app/Modules/{$key}");
        $migrationsDir = "{$moduleRoot}/database/migrations";
        mkdir($migrationsDir, 0o775, true);
        file_put_contents($moduleRoot . '/module.json', json_encode([
            'name' => $key,
            'version' => '1.1',
            'dependencies' => ['flute' => '^2.0'],
        ]));
        $this->writeMigration($migrationsDir, "20300101.000000_0_create_{$table}", "Upd{$suffix}", $table);
        if ($emptyDown) {
            $file = $migrationsDir . "/20300101.000000_0_create_{$table}.php";
            file_put_contents($file, str_replace(
                "\$this->table('{$table}')->drop();",
                '',
                (string) file_get_contents($file),
            ));
        }
        if ($brokenNext) {
            file_put_contents($migrationsDir . "/20300102.000000_0_broken_{$table}.php", <<<PHP
                <?php

                use Cycle\\Migrations\\Migration;

                class Broken{$suffix} extends Migration
                {
                    public function up(): void
                    {
                        throw new \\RuntimeException('up failed');
                    }

                    public function down(): void
                    {
                    }
                }
                PHP);
        }

        if ($halfway) {
            file_put_contents($migrationsDir . "/20300102.000000_0_half_{$table}.php", <<<PHP
                <?php

                use Cycle\\Migrations\\Migration;

                class Half{$suffix} extends Migration
                {
                    public function up(): void
                    {
                        \$this->table('{$table}_half')->addColumn('id', 'primary')->create();
                        throw new \\RuntimeException('up failed halfway');
                    }

                    public function down(): void
                    {
                        \$this->table('{$table}_half')->drop();
                    }
                }
                PHP);
        }

        $row = new Module();
        $row->key = $key;
        $row->name = $key;
        $row->status = ModuleManager::DISABLED;
        $row->installedVersion = '1.0';
        $row->save();

        $manager = app(ModuleManager::class);
        events()->addListener(ModuleUpdateEvent::NAME, static function (): void {
            throw new RuntimeException('listener failed');
        });

        try {
            $manager->refreshModules();
            $module = $manager->getModule($key);

            try {
                ( new ModuleUpdate() )->action($module, $manager);
                self::fail('the update must fail');
            } catch (\Throwable $e) {
                self::assertInstanceOf($expect, $e);
            }

            return [Module::findOne(['key' => $key])?->installedVersion, $this->tableExists($table)];
        } finally {
            Module::findOne(['key' => $key])?->delete();
            $this->dropTable($table);
            $this->dropTable($table . '_half');
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            $this->removeTree($moduleRoot);
        }
    }

    private function writeMigration(string $dir, string $file, string $class, string $table): void
    {
        file_put_contents($dir . '/' . $file . '.php', <<<PHP
            <?php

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
            PHP);
    }

    private function createTable(string $table): string
    {
        $row = db()->query("SHOW CREATE TABLE `{$table}`")->fetch();

        return is_array($row) ? (string) end($row) : '';
    }

    private function columnDefinition(string $table, string $column): string
    {
        preg_match('/^\s*`' . $column . '` (.+?),?$/m', $this->createTable($table), $m);

        return $m[1] ?? 'VARCHAR(255) NULL';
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

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
