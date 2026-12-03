<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Reads the shared cache epoch file and restarts resident workers: runs alone. */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WorkerConfigSaveTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        array_map('unlink', glob((string) getenv('CONFIG_WRITE_DIRECTORY') . '/zzworker*.php') ?: []);
        parent::tearDown();
    }

    public function test_a_setting_saved_in_a_worker_keeps_the_cache_and_its_replay_marks(): void
    {
        define('FLUTE_WORKER', true);
        $this->bootApp();
        $key = 'zzworker.replay.' . bin2hex(random_bytes(4));
        cache()->set($key, 'spent', 600);
        $epoch = (string) @file_get_contents(cache_epoch_path());

        config()->set('zzworker', ['flag' => true]);
        config()->save();

        self::assertSame($epoch, (string) @file_get_contents(cache_epoch_path()));
        self::assertSame('spent', cache()->get($key));
        cache()->delete($key);
    }

    /** A command's save (install:reset, a cron task) reaches workers that are already running. */
    public function test_a_setting_saved_outside_a_worker_still_restarts_the_workers(): void
    {
        $this->bootApp();
        self::assertFalse(defined('FLUTE_WORKER'));
        $file = ( new \ReflectionMethod(\Flute\Core\Runtime\WorkerRuntime::class, 'generationPath') )->invoke(null);
        $before = (string) @file_get_contents($file);

        config()->set('zzworker', ['flag' => bin2hex(random_bytes(4))]);
        config()->save();

        self::assertNotSame($before, (string) @file_get_contents($file));
    }

    /**
     * The real theme switch: the cancellable event comes first and must find no signal yet; the signal goes up once,
     * after the theme rows and the theme caches.
     */
    public function test_a_theme_switch_restarts_the_workers_after_the_theme_is_stored(): void
    {
        $this->bootApp();
        $file = ( new \ReflectionMethod(\Flute\Core\Runtime\WorkerRuntime::class, 'generationPath') )->invoke(null);
        $before = (string) @file_get_contents($file);
        $seen = [];
        $read = static function (string $step) use (&$seen, $file): void {
            $seen[$step] = (string) @file_get_contents($file);
        };
        events()->addListener(\Flute\Core\Theme\Events\ThemeInstalled::NAME, static fn() => $read('event'));
        $actions = new class(app(\Flute\Core\Theme\ThemeManager::class), $read) extends \Flute\Core\Theme\ThemeActions {
            public function __construct(
                \Flute\Core\Theme\ThemeManager $manager,
                private readonly \Closure $read,
            ) {
                parent::__construct($manager);
            }

            protected function updateThemeStatus(string $themeName, string $status): void
            {
                parent::updateThemeStatus($themeName, $status);
                ( $this->read )('rows');
            }

            protected function clearThemeRelatedCaches(): void
            {
                parent::clearThemeRelatedCaches();
                ( $this->read )('caches');
            }
        };

        $actions->installTheme('standard');

        self::assertSame(['event' => $before, 'rows' => $before, 'caches' => $before], $seen);
        self::assertNotSame($before, (string) @file_get_contents($file), 'signalled once it is stored');
    }

    /** The translation flush is part of a module action, not its end: the action signals once it is all written. */
    public function test_the_module_cache_flush_alone_does_not_restart_the_workers(): void
    {
        $this->bootApp();
        $file = ( new \ReflectionMethod(\Flute\Core\Runtime\WorkerRuntime::class, 'generationPath') )->invoke(null);
        $before = (string) @file_get_contents($file);
        $module = new class {
            use \Flute\Core\ModulesManager\Actions\Concerns\FlushesTranslationCache;

            public function flush(): void
            {
                $this->flushCompiledTranslations();
            }
        };

        $module->flush();

        self::assertSame($before, (string) @file_get_contents($file));
    }

    /**
     * Settings saved elsewhere since this worker booted, the database ones included: its services were built from the
     * old ones, so the request gets a retry before any of them runs, and the worker leaves.
     */
    public function test_a_worker_behind_another_save_answers_before_any_application_code(): void
    {
        $this->bootApp();
        $generation = sys_get_temp_dir() . '/flute-worker-generation-' . bin2hex(random_bytes(6));
        file_put_contents($generation, '1');
        $ran = 0;
        $worker = new \Flute\Core\Runtime\WorkerRuntime(
            app(),
            static function () use (&$ran): bool {
                $ran++;

                return true;
            },
            null,
            null,
            $generation,
        );
        file_put_contents($generation, '2');
        $before = (string) db()->query('SELECT DATABASE()')->fetchColumn();

        try {
            ob_start();
            ( new \ReflectionMethod($worker, 'handle') )->invoke($worker);
            $out = (string) ob_get_clean();
        } finally {
            @unlink($generation);
        }

        self::assertStringContainsString('restarting', $out, 'plain text for a form sent without scripts');
        self::assertSame(0, $ran);
        self::assertTrue(( new \ReflectionProperty(\Flute\Core\Runtime\WorkerRuntime::class, 'retiring') )->getValue());
        self::assertSame($before, (string) db()->query('SELECT DATABASE()')->fetchColumn());
    }
}
