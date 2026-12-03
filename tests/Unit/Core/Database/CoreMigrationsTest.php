<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\DatabaseManager;
use Cycle\Migrations\Migrator;
use Flute\Core\Database\Concerns\HandlesMigrations;
use Flute\Core\Database\CoreMigrations;
use Flute\Tests\Support\FluteTestCase;

final class CoreMigrationsTest extends FluteTestCase
{
    private string $base;

    private string $coreDir;

    private string $siteDir;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-core-migrations-' . bin2hex(random_bytes(6));
        $this->coreDir = $this->base . '/' . CoreMigrations::DIR;
        $this->siteDir = $this->base . '/' . CoreMigrations::SITE_DIR;
        mkdir($this->coreDir, 0o775, true);
        mkdir($this->siteDir, 0o775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_moved_migrations_stay_executed(): void
    {
        $names = $this->shippedNames();
        foreach ($names as $name) {
            copy(self::projectPath(CoreMigrations::DIR . '/' . $name), $this->siteDir . '/' . $name);
        }

        $db = $this->connection();
        self::assertCount(count($names), $db->markMigrationsExecuted($this->siteDir));

        foreach ($names as $name) {
            rename($this->siteDir . '/' . $name, $this->coreDir . '/' . $name);
        }
        self::assertSame([], $db->getPendingMigrations($this->coreDir));

        foreach ($names as $name) {
            copy($this->coreDir . '/' . $name, $this->siteDir . '/' . $name);
        }
        self::assertCount(2 * count($names), $db->getMigrationsStatus($this->coreDir), 'old copies are read twice');

        self::assertSame($names, CoreMigrations::forgetSiteCopies($this->base, $names));

        $status = $db->getMigrationsStatus($this->coreDir);
        self::assertCount(count($names), $status);
        self::assertCount(count($names), array_unique(array_column($status, 'name')));
        self::assertSame([], array_filter($status, static fn(array $row): bool => !$row['executed']));
    }

    public function test_site_migration_in_storage_still_runs(): void
    {
        file_put_contents(
            $this->siteDir . '/20991231.000000_0_0_default_site_own_table.php',
            "<?php\nnamespace Migration;\nclass SiteOwnTable extends \\Cycle\\Migrations\\Migration {\n"
            . "    public function up(): void {}\n    public function down(): void {}\n}\n",
        );

        self::assertSame(['0_default_site_own_table'], $this->connection()->getPendingMigrations($this->coreDir));
    }

    public function test_forget_site_copies_keeps_unknown_files(): void
    {
        file_put_contents($this->siteDir . '/20250101.000000_0_0_default_core.php', '<?php');
        file_put_contents($this->siteDir . '/20991231.000000_0_0_default_owner.php', '<?php');

        $deleted = CoreMigrations::forgetSiteCopies(
            $this->base,
            [
                '20250101.000000_0_0_default_core.php',
                '20250102.000000_0_0_default_absent.php',
                '../../escape.php',
            ],
        );

        self::assertSame(['20250101.000000_0_0_default_core.php'], $deleted);
        self::assertFileExists($this->siteDir . '/20991231.000000_0_0_default_owner.php');
        self::assertFileDoesNotExist($this->siteDir . '/20250101.000000_0_0_default_core.php');
    }

    public function test_core_and_site_dirs_are_read_together(): void
    {
        self::assertSame(
            '/srv/site/storage/migrations',
            CoreMigrations::companionOf('/srv/site/app/Core/Database/Migrations/'),
        );
        self::assertSame(
            '/srv/site/app/Core/Database/Migrations',
            CoreMigrations::companionOf('/srv/site/storage/migrations'),
        );
        self::assertNull(CoreMigrations::companionOf('/srv/site/app/Modules/Example/database/migrations'));
    }

    /** @return list<string> */
    private function shippedNames(): array
    {
        $names = array_map(basename(...), glob(self::projectPath(CoreMigrations::DIR) . '/*.php') ?: []);
        self::assertNotSame([], $names);

        return $names;
    }

    private function connection(): object
    {
        $dbal = new DatabaseManager(new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => [
                'sqlite' => new SQLiteDriverConfig(
                    connection: new FileConnectionConfig(database: $this->base . '/site.db'),
                ),
            ],
        ]));

        return new class($dbal) {
            use HandlesMigrations;

            protected Migrator $migrator;

            public function __construct(
                protected ?DatabaseManager $migrationDbal,
            ) {
            }
        };
    }
}
