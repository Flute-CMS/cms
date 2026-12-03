<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Update;

use Flute\Core\App;
use Flute\Core\Database\CoreMigrations;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Storage\Backup\BackupExclusions;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Core\Storage\Backup\PdoDumper;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\AppSteps;
use Flute\Core\Update\Runner\UpdateFinisher;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Updaters\CmsPackageRecord;
use Flute\Tests\Support\IntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AppStepsTest extends IntegrationTestCase
{
    /** @var list<string> */
    private array $files = [];

    /** @var list<string> */
    private array $names = [];

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratch = sys_get_temp_dir() . '/flute-appsteps-' . bin2hex(random_bytes(6));
        mkdir($this->scratch);
    }

    protected function tearDown(): void
    {
        if ($this->names !== []) {
            App::getInstance()->get(DatabaseConnection::class)->rollbackMigrationsNamed(
                CoreMigrations::DIR,
                $this->names,
            );
        }
        array_map(unlink(...), $this->files);
        exec('rm -rf ' . escapeshellarg($this->scratch));
        parent::tearDown();
    }

    public function test_migrations_step_applies_one_per_call_and_records_names(): void
    {
        $app = $this->bootApp();
        $this->migrations(2);
        $steps = $this->steps($app, self::projectPath());

        $j = $steps->dispatch('migrate', 'migrations', $this->journal(), microtime(true) + 8);
        self::assertSame('more', $j['next']);
        self::assertCount(1, $j['migrations_applied']);
        unset($j['next']);
        $j = $steps->dispatch('migrate', 'migrations', $j, microtime(true) + 8);
        unset($j['next']);
        $j = $steps->dispatch('migrate', 'migrations', $j, microtime(true) + 8);

        self::assertArrayNotHasKey('next', $j);
        $this->names = $j['migrations_applied'];
        self::assertCount(2, $this->names);
        self::assertStringContainsString('appsteps_' . $this->suffix() . '_0', $this->names[0]);
        self::assertStringContainsString('appsteps_' . $this->suffix() . '_1', $this->names[1]);
        self::assertTrue($this->tableExists('appsteps_' . $this->suffix() . '_1'));
    }

    public function test_a_migration_is_in_the_journal_on_disk_before_it_runs(): void
    {
        $app = $this->bootApp();
        $this->migrations(
            1,
            up: 'file_put_contents(getenv("APPSTEPS_SEEN"), file_get_contents(getenv("APPSTEPS_JOURNAL")));',
        );
        $journal = $this->scratch . '/storage/app/update/journal.json';
        mkdir(dirname($journal), 0o775, true);
        file_put_contents($journal, (string) json_encode($this->journal()));
        putenv('APPSTEPS_JOURNAL=' . $journal);
        putenv('APPSTEPS_SEEN=' . $this->scratch . '/seen.json');

        $j = $this->steps($app, $this->scratch)->dispatch('migrate', 'migrations', $this->journal(), 0.0);

        $this->names = $j['migrations_applied'];
        $seen = json_decode((string) file_get_contents($this->scratch . '/seen.json'), true);
        self::assertSame($this->names, $seen['migrations_applied']);
    }

    public function test_rollback_migrations_undoes_exactly_the_batch(): void
    {
        $app = $this->bootApp();
        $this->migrations(2);
        $this->names = $app->get(DatabaseConnection::class)->runMigrations();
        self::assertCount(2, $this->names);

        $j = $this->steps($app, self::projectPath())->dispatch(
            'rollback',
            'migrations',
            ['migrations_applied' => [$this->names[1]]] + $this->journal(),
            0.0,
        );

        self::assertSame([], $j['migrations_applied']);
        self::assertTrue($this->tableExists('appsteps_' . $this->suffix() . '_0'));
        self::assertFalse($this->tableExists('appsteps_' . $this->suffix() . '_1'));
    }

    public function test_verify_fails_on_version_mismatch(): void
    {
        $steps = $this->steps($this->bootApp(), self::projectPath());

        self::assertSame(
            App::VERSION,
            $steps->dispatch('verify', 'smoke', ['to' => App::VERSION] + $this->journal(), 0.0)['to'],
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^stale_code: /');
        $steps->dispatch('verify', 'smoke', ['to' => '9.9.9'] + $this->journal(), 0.0);
    }

    public function test_finish_of_a_restore_records_the_kept_manifest_and_keeps_the_config_snapshot(): void
    {
        $app = $this->bootApp();
        $site = $this->scratch . '/site';
        $manifest = static fn(string $version): array => [
            'format' => 1,
            'version' => $version,
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'php' => '>=8.2',
            'extensions' => [],
            'owned' => ['dirs' => ['app/Core'], 'trees' => [], 'files' => [], 'data' => [], 'seed_if_absent' => []],
            'files' => ['app/Core/App.php' => hash('sha256', '<?php ' . $version)],
            'migrations' => [],
        ];
        $record = new CmsPackageRecord($site);
        mkdir(dirname($record->releaseFile('2.0.0')), 0o775, true);
        mkdir($site . '/storage/app/update/cms-package/config', 0o775, true);
        file_put_contents($site . '/storage/app/update/cms-package/config/app.php', '<?php return ["kept" => 1];');
        file_put_contents($record->releaseFile('2.0.0'), json_encode($manifest('2.0.0')));
        file_put_contents($site . '/' . CmsPackageRecord::INSTALLED, json_encode($manifest('2.0.1')));
        mkdir($site . '/storage/app/update/runner-r1', 0o775, true);

        $j = ( new UpdateFinisher($site, $app) )->finish([
            'id' => 'r1',
            'mode' => 'restore',
            'from' => '2.0.1',
            'to' => '2.0.0',
            'restore_id' => 'u1',
            'paths' => ['runner' => 'storage/app/update/runner-r1'],
        ] + $this->journal());

        self::assertSame('finished', end($j['log'])['code']);
        self::assertSame(
            '2.0.0',
            json_decode((string) file_get_contents($site . '/' . CmsPackageRecord::INSTALLED), true)['version'],
        );
        self::assertFileExists($record->releaseFile('2.0.1'));
        self::assertSame(
            '<?php return ["kept" => 1];',
            file_get_contents($site . '/storage/app/update/cms-package/config/app.php'),
        );
        self::assertDirectoryDoesNotExist($site . '/storage/app/update/runner-r1');
        $history = json_decode((string) file_get_contents($site . '/' . UpdateFinisher::HISTORY), true);
        self::assertSame(['r1', 'restore', '2.0.1', '2.0.0'], [
            $history[0]['id'],
            $history[0]['mode'],
            $history[0]['from'],
            $history[0]['to'],
        ]);
    }

    public function test_finish_keeps_two_parked_versions(): void
    {
        $app = $this->bootApp();
        $site = $this->scratch . '/site';
        $stage = 'storage/app/update/stage/u1';
        $manifest = [
            'format' => 1,
            'version' => '2.0.2',
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'php' => '>=8.2',
            'extensions' => [],
            'owned' => ['dirs' => ['app/Core'], 'trees' => [], 'files' => [], 'data' => [], 'seed_if_absent' => []],
            'files' => ['app/Core/App.php' => hash('sha256', '<?php')],
            'migrations' => [],
        ];
        foreach (['2.0.1-aaaaaaaa', '2.0.0-bbbbbbbb', '1.9.0-cccccccc'] as $parked) {
            mkdir($site . '/app/.Core.flute-' . $parked, 0o775, true);
            mkdir(
                $site . '/storage/app/update/backup/' . substr($parked, -8) . '-0000-4000-8000-000000000000',
                0o775,
                true,
            );
        }
        mkdir($site . '/' . $stage . '/config', 0o775, true);
        file_put_contents($site . '/' . $stage . '/' . ReleaseManifest::FILE, json_encode($manifest));
        file_put_contents($site . '/' . $stage . '/config/app.php', '<?php return [];');
        file_put_contents($site . '/' . CmsPackageRecord::INSTALLED, json_encode(['version' => '2.0.1'] + $manifest));

        $j = ( new UpdateFinisher($site, $app) )->finish([
            'id' => 'u1',
            'from' => '2.0.1',
            'to' => '2.0.2',
            'paths' => ['stage' => $stage],
        ] + $this->journal());

        self::assertSame('finished', end($j['log'])['code']);
        self::assertDirectoryExists($site . '/app/.Core.flute-2.0.1-aaaaaaaa');
        self::assertDirectoryExists($site . '/app/.Core.flute-2.0.0-bbbbbbbb');
        self::assertDirectoryDoesNotExist($site . '/app/.Core.flute-1.9.0-cccccccc');
        self::assertSame(
            ['aaaaaaaa-0000-4000-8000-000000000000', 'bbbbbbbb-0000-4000-8000-000000000000'],
            array_map(basename(...), glob($site . '/storage/app/update/backup/*') ?: []),
        );
        self::assertDirectoryDoesNotExist($site . '/' . $stage);
        self::assertSame(
            '2.0.2',
            json_decode((string) file_get_contents($site . '/' . CmsPackageRecord::INSTALLED), true)['version'],
        );
        self::assertFileExists($site . '/storage/app/update/releases/2.0.1.json');
        self::assertFileExists($site . '/storage/app/update/cms-package/config/app.php');
        self::assertSame(
            'u1',
            json_decode((string) file_get_contents($site . '/' . UpdateFinisher::HISTORY), true)[0]['id'],
        );
    }

    public function test_web_dump_step_resumes_from_cursor(): void
    {
        $app = $this->bootApp();
        $pdo = ( new DatabaseDumper() )->pdo();
        $keep = ['flute_users', 'flute_roles'];
        $all = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $dumper = new PdoDumper($pdo, new BackupExclusions(array_values(array_diff($all, $keep))));
        $steps = new AppSteps($this->scratch, $app, new SignedRelease(new ReleaseKeys([])), $dumper);

        $j = $steps->dispatch('switch', 'dump', $this->journal(), 0.0);
        self::assertSame('more', $j['next']);
        $calls = 1;
        while (( $j['next'] ?? null ) === 'more') {
            unset($j['next']);
            $j = json_decode((string) json_encode($steps->dispatch('switch', 'dump', $j, 0.0)), true);
            $calls++;
        }

        self::assertGreaterThan(1, $calls);
        self::assertTrue($j['db_dump']['done']);
        $sql = (string) file_get_contents('compress.zlib://' . $j['db_dump']['file']);
        self::assertStringContainsString('CREATE TABLE `flute_users`', $sql);
        self::assertStringContainsString('INSERT INTO `flute_users`', $sql);
        self::assertStringNotContainsString('`flute_migrations`', $sql);
        self::assertSame($this->scratch . '/' . AppSteps::DUMPS . '/u1.sql.gz', $j['db_dump']['file']);
    }

    private function steps(App $app, string $base): AppSteps
    {
        return new AppSteps($base, $app, new SignedRelease(new ReleaseKeys([])));
    }

    /** @return array<string, mixed> */
    private function journal(): array
    {
        return ['format' => 1, 'id' => 'u1', 'from' => '2.0.0', 'to' => '2.0.1', 'mode' => 'update', 'log' => []];
    }

    private function migrations(int $count, string $up = ''): void
    {
        // A fresh checkout has no site migration directory; a site gets one on its first generated migration.
        @mkdir(self::projectPath(CoreMigrations::SITE_DIR), 0o775, true);
        for ($i = 0; $i < $count; $i++) {
            $class = 'AppSteps' . ucfirst($this->suffix()) . $i;
            $table = 'appsteps_' . $this->suffix() . '_' . $i;
            $file = self::projectPath(sprintf(
                '%s/20991231.%06d_0_0_default_%s.php',
                CoreMigrations::SITE_DIR,
                $i,
                $table,
            ));
            file_put_contents($file, <<<PHP
                <?php

                namespace Migration;

                use Cycle\\Migrations\\Migration;

                class {$class} extends Migration
                {
                    protected const DATABASE = 'default';

                    public function up(): void
                    {
                        {$up}
                        \$this->table('{$table}')->addColumn('id', 'primary')->create();
                    }

                    public function down(): void
                    {
                        \$this->table('{$table}')->drop();
                    }
                }
                PHP);
            $this->files[] = $file;
        }
    }

    private function suffix(): string
    {
        static $suffix = null;

        return $suffix ??= bin2hex(random_bytes(3));
    }

    private function tableExists(string $table): bool
    {
        return db()->hasTable($table);
    }
}
