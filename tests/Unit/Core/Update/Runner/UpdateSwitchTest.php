<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Runtime\WorkerRuntime;
use Flute\Tests\Support\FluteTestCase;
use FluteUpdateRunner;
use FluteUpdateSwitch;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class UpdateSwitchTest extends FluteTestCase
{
    private const ID = 'a1b2c3d4-0000-4000-8000-000000000001';

    private const STAGE = 'storage/app/update/stage/' . self::ID;

    private const OWNED = [
        'dirs' => ['app/Core', 'vendor'],
        'trees' => ['public/assets'],
        'files' => ['public/index.php', 'flute'],
        'data' => ['storage/app/icons/sprites'],
        'seed_if_absent' => ['public/.htaccess'],
    ];

    private string $base;

    private string|false $generationEnv = false;

    protected function setUp(): void
    {
        require_once self::projectPath('bootstrap/update-switch.php');
        // A parallel worker points this at a folder of its own the temporary site does not have.
        $this->generationEnv = getenv('WORKER_GENERATION_FILE');
        putenv('WORKER_GENERATION_FILE');
        $this->base = sys_get_temp_dir() . '/flute-switch-' . bin2hex(random_bytes(6)) . '/';

        $old = [
            'app/Core/VERSION' => '1',
            'vendor/VERSION' => '1',
            'public/index.php' => 'index 1',
            'flute' => 'flute 1',
            'public/assets/a.css' => 'a 1',
            'public/assets/gone.css' => 'gone 1',
            'storage/app/icons/sprites/VERSION' => '1',
        ];
        $new = [
            'app/Core/VERSION' => '2',
            'vendor/VERSION' => '2',
            'public/index.php' => 'index 2',
            'flute' => 'flute 2',
            'public/assets/a.css' => 'a 2',
            'public/assets/sub/b.css' => 'b 2',
            'storage/app/icons/sprites/VERSION' => '2',
            'public/.htaccess' => 'seed 2',
        ];
        $this->put('', [...$old, 'public/assets/uploads/photo.png' => 'the owner\'s']);
        $this->put(self::STAGE . '/', $new);
        file_put_contents(
            $this->base . self::STAGE . '/flute-release.json',
            json_encode($this->manifest('2.0.1', $new)),
        );
        file_put_contents($this->base . FluteUpdateSwitch::INSTALLED, json_encode($this->manifest('2.0.0', $old)));
    }

    protected function tearDown(): void
    {
        putenv(
            $this->generationEnv === false
                ? 'WORKER_GENERATION_FILE'
                : 'WORKER_GENERATION_FILE=' . $this->generationEnv,
        );
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_happy_switch_swaps_every_owned_dir_and_parks_old(): void
    {
        $j = $this->switchThrough('seed');

        self::assertSame('2', $this->read('app/Core/VERSION'));
        self::assertSame('2', $this->read('vendor/VERSION'));
        self::assertSame('2', $this->read('storage/app/icons/sprites/VERSION'));
        self::assertSame('1', $this->read('app/.Core.flute-2.0.0-a1b2c3d4/VERSION'));
        self::assertSame('1', $this->read('.vendor.flute-2.0.0-a1b2c3d4/VERSION'));
        self::assertSame('index 2', $this->read('public/index.php'));
        self::assertSame('b 2', $this->read('public/assets/sub/b.css'));
        self::assertSame('seed 2', $this->read('public/.htaccess'));
        self::assertSame(['public/.htaccess'], $j['files_new']);
        self::assertSame(
            ['app/Core' => 'swapped', 'vendor' => 'swapped', 'storage/app/icons/sprites' => 'swapped'],
            $j['dirs'],
        );
        self::assertSame('index 1', $this->read('storage/app/update/backup/' . self::ID . '/public/index.php'));
        self::assertDirectoryDoesNotExist($this->base . self::STAGE . '/app/Core');
    }

    public function test_retry_after_kill_between_park_and_move(): void
    {
        $before = $this->journal();
        rename($this->base . 'app/Core', $this->base . 'app/.Core.flute-2.0.0-a1b2c3d4');
        rename($this->base . self::STAGE . '/app/Core', $this->base . 'app/Core');
        rename($this->base . 'vendor', $this->base . '.vendor.flute-2.0.0-a1b2c3d4');

        $j = FluteUpdateSwitch::dirs($this->base, $before);

        self::assertSame(['app/Core' => 'swapped', 'vendor' => 'swapped'], $j['dirs']);
        self::assertSame('2', $this->read('app/Core/VERSION'));
        self::assertSame('2', $this->read('vendor/VERSION'));
        self::assertSame('1', $this->read('app/.Core.flute-2.0.0-a1b2c3d4/VERSION'));
        self::assertSame('1', $this->read('.vendor.flute-2.0.0-a1b2c3d4/VERSION'));

        $again = FluteUpdateSwitch::dirs($this->base, $before);
        self::assertSame($j['dirs'], $again['dirs'], 'a second retry changes nothing');
    }

    public function test_rename_never_targets_existing_path(): void
    {
        mkdir($this->base . 'app/.Core.flute-2.0.0-a1b2c3d4');

        try {
            FluteUpdateSwitch::dirs($this->base, $this->journal());
            self::fail('renamed onto an existing directory');
        } catch (RuntimeException $e) {
            self::assertStringStartsWith('target_exists:', $e->getMessage());
        }

        self::assertSame('1', $this->read('app/Core/VERSION'));
        self::assertSame('2', $this->read(self::STAGE . '/app/Core/VERSION'));
    }

    /** @return iterable<string, array{string}> */
    public static function switchSteps(): iterable
    {
        foreach (['dirs', 'files', 'trees', 'data', 'seed'] as $step) {
            yield $step => [$step];
        }
    }

    #[DataProvider('switchSteps')]
    public function test_rollback_from_each_switch_step_restores_old_markers(string $last): void
    {
        $j = $this->switchThrough($last);

        foreach (['undoDirs', 'undoFiles', 'undoTrees', 'undoData'] as $undo) {
            $j = FluteUpdateSwitch::$undo($this->base, $j);
        }

        $this->assertOldSite();
        self::assertSame('2', $this->read(self::STAGE . '/app/Core/VERSION'), 'the new code is back in the stage');
        self::assertSame([], glob($this->base . '{,app/}.*.flute-*', GLOB_BRACE) ?: []);
    }

    public function test_restore_mode_swaps_back_to_parked_version(): void
    {
        $this->switchThrough('seed');
        $releases = $this->base . FluteUpdateSwitch::RELEASES;
        mkdir($releases, 0o775, true);
        copy($this->base . FluteUpdateSwitch::INSTALLED, $releases . '/2.0.0.json');
        copy($this->base . self::STAGE . '/flute-release.json', $releases . '/2.0.1.json');
        copy($releases . '/2.0.1.json', $this->base . FluteUpdateSwitch::INSTALLED);

        $j = [
            'format' => 1,
            'id' => 'f0e1d2c3-0000-4000-8000-000000000002',
            'from' => '2.0.1',
            'to' => '2.0.0',
            'mode' => 'restore',
            'restore_id' => self::ID,
            'dirs' => [],
        ];
        foreach (['dirs', 'files', 'trees', 'data'] as $step) {
            $j = FluteUpdateSwitch::$step($this->base, $j);
        }

        self::assertSame('1', $this->read('app/Core/VERSION'));
        self::assertSame('1', $this->read('vendor/VERSION'));
        self::assertSame('1', $this->read('storage/app/icons/sprites/VERSION'));
        self::assertSame('index 1', $this->read('public/index.php'));
        self::assertSame('a 1', $this->read('public/assets/a.css'));
        self::assertSame('gone 1', $this->read('public/assets/gone.css'));
        self::assertFileDoesNotExist($this->base . 'public/assets/sub/b.css');
        self::assertSame(
            '2',
            $this->read('app/.Core.flute-2.0.1-f0e1d2c3/VERSION'),
            'the version left is parked in turn',
        );
    }

    public function test_tree_delete_list_comes_from_previous_manifest(): void
    {
        file_put_contents($this->base . 'public/assets/mine.css', 'the owner\'s');

        $this->switchThrough('trees');

        self::assertFileDoesNotExist($this->base . 'public/assets/gone.css');
        self::assertSame('gone 1', $this->read('storage/app/update/backup/' . self::ID . '/public/assets/gone.css'));
        self::assertSame('the owner\'s', $this->read('public/assets/mine.css'));
        self::assertSame('the owner\'s', $this->read('public/assets/uploads/photo.png'));
    }

    public function test_trees_resume_from_the_cursor(): void
    {
        $j = $this->switchThrough('files');

        $j = FluteUpdateSwitch::trees($this->base, $j, microtime(true) - 1);
        self::assertSame(['more', 0], [$j['next'], $j['tree_cursor']]);
        unset($j['next']);

        $j = FluteUpdateSwitch::trees($this->base, $j, microtime(true) + 5);
        self::assertArrayNotHasKey('next', $j);
        self::assertSame(3, $j['tree_cursor']);
        self::assertSame('a 2', $this->read('public/assets/a.css'));
    }

    public function test_generation_file_matches_worker_runtime(): void
    {
        putenv('WORKER_GENERATION_FILE');
        self::assertSame(WorkerRuntime::generationFile($this->base), FluteUpdateRunner::generationFile($this->base));

        putenv('WORKER_GENERATION_FILE=storage/app/other_generation');
        try {
            self::assertSame(
                WorkerRuntime::generationFile($this->base),
                FluteUpdateRunner::generationFile($this->base),
            );
            FluteUpdateSwitch::opcache($this->base, $this->journal());
            self::assertFileExists($this->base . 'storage/app/other_generation');
        } finally {
            putenv('WORKER_GENERATION_FILE');
        }
    }

    public function test_drain_waits_and_signals_the_workers(): void
    {
        $j = FluteUpdateSwitch::drain($this->base, $this->journal());

        self::assertSame('wait', $j['next']);
        self::assertGreaterThanOrEqual(time() + 5, $j['drain_until']);
        self::assertFileExists(FluteUpdateRunner::generationFile($this->base));

        unset($j['next']);
        $j['drain_until'] = time() - 1;
        self::assertArrayNotHasKey('next', FluteUpdateSwitch::drain($this->base, $j));
    }

    /** @return array<string, mixed> */
    private function switchThrough(string $last): array
    {
        $j = $this->journal();
        foreach (['dirs', 'files', 'trees', 'data', 'seed'] as $step) {
            $j = FluteUpdateSwitch::$step($this->base, $j);
            if ($step === $last) {
                break;
            }
        }

        return $j;
    }

    private function assertOldSite(): void
    {
        self::assertSame('1', $this->read('app/Core/VERSION'));
        self::assertSame('1', $this->read('vendor/VERSION'));
        self::assertSame('1', $this->read('storage/app/icons/sprites/VERSION'));
        self::assertSame('index 1', $this->read('public/index.php'));
        self::assertSame('flute 1', $this->read('flute'));
        self::assertSame('a 1', $this->read('public/assets/a.css'));
        self::assertSame('gone 1', $this->read('public/assets/gone.css'));
        self::assertFileDoesNotExist($this->base . 'public/assets/sub/b.css');
        self::assertFileDoesNotExist($this->base . 'public/.htaccess');
        self::assertSame('the owner\'s', $this->read('public/assets/uploads/photo.png'));
    }

    /** @return array<string, mixed> */
    private function journal(): array
    {
        return [
            'format' => 1,
            'id' => self::ID,
            'from' => '2.0.0',
            'to' => '2.0.1',
            'mode' => 'update',
            'paths' => ['stage' => self::STAGE],
            'dirs' => [],
            'files_new' => [],
        ];
    }

    /**
     * @param array<string, string> $files
     * @return array<string, mixed>
     */
    private function manifest(string $version, array $files): array
    {
        $hashes = [];
        foreach ($files as $path => $body) {
            if (!str_starts_with($path, 'public/.htaccess')) {
                $hashes[$path] = hash('sha256', $body);
            }
        }

        return ['format' => 1, 'version' => $version, 'owned' => self::OWNED, 'files' => $hashes];
    }

    /** @param array<string, string> $files */
    private function put(string $root, array $files): void
    {
        foreach ($files as $path => $body) {
            $file = $this->base . $root . $path;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0o775, true);
            }
            file_put_contents($file, $body);
        }
    }

    private function read(string $path): string
    {
        return (string) @file_get_contents($this->base . $path);
    }
}
