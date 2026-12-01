<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Runtime;

use Flute\Core\App;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class WorkerEpochRetireTest extends FluteTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_worker_refreshes_a_due_grant_after_the_request_returns(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-grant-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/epoch', '1');
        $GLOBALS['worker_epoch_test'] = ['file' => $dir . '/epoch', 'calls' => 0];
        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';
        require_once self::projectPath('app/Helpers/Utils.php');

        $app = self::appWithContainer();
        ( new ReflectionProperty(App::class, 'consoleApplication') )->setValue($app, new class() extends Application {
            public function run(?InputInterface $input = null, ?OutputInterface $output = null): int
            {
                echo 'response';

                return 0;
            }
        });
        $now = time();
        $grant = static fn(int $issued): array => [
            'payload' => base64_encode(json_encode([
                'issued_at' => $issued,
                'refresh_at' => $issued + 21600,
                'grace_until' => $issued + 172800,
                'domain' => 'example.com',
            ], JSON_THROW_ON_ERROR)),
            'signature' => base64_encode(str_repeat('s', 64)),
        ];
        $fetches = 0;
        self::assertTrue(InstallationGrantCache::store($dir, 'worker-token', $grant($now - 28800), 'example.com'));
        try {
            ( new WorkerRuntime($app, epochFile: $dir . '/epoch', afterResponse: static function () use (
                $dir,
                $grant,
                $now,
                &$fetches,
            ): void {
                InstallationGrantCache::refreshIfDue(
                    $dir,
                    'worker-token',
                    static function () use ($grant, $now, &$fetches): array {
                        self::assertSame(['response'], $GLOBALS['worker_epoch_test']['out']);
                        ++$fetches;

                        return $grant($now);
                    },
                    'example.com',
                );
            }) )->serve();
            self::assertSame(2, $GLOBALS['worker_epoch_test']['calls']);
            self::assertSame(1, $fetches);
            self::assertSame(0, InstallationGrantCache::status($dir, 'worker-token', $now)['age']);
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_worker_retires_once_another_process_bumps_the_epoch(): void
    {
        $epoch = sys_get_temp_dir() . '/flute-worker-epoch-' . bin2hex(random_bytes(6));
        file_put_contents($epoch, '1');
        $GLOBALS['worker_epoch_test'] = ['file' => $epoch, 'calls' => 0];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        $app = ( new ReflectionClass(App::class) )->newInstanceWithoutConstructor();
        ( new WorkerRuntime($app, static fn(): bool => true, null, $epoch) )->serve();
        @unlink($epoch);

        self::assertSame(2, $GLOBALS['worker_epoch_test']['calls']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_saved_setting_retires_the_worker_and_leaves_the_cache_epoch_alone(): void
    {
        $epoch = sys_get_temp_dir() . '/flute-worker-epoch-' . bin2hex(random_bytes(6));
        $generation = $epoch . '-generation';
        file_put_contents($epoch, '1');
        $GLOBALS['worker_epoch_test'] = [
            'file' => $epoch,
            'calls' => 0,
            'bump' => static fn() => WorkerRuntime::restartAll($generation),
        ];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        $app = ( new ReflectionClass(App::class) )->newInstanceWithoutConstructor();
        ( new WorkerRuntime($app, static fn(): bool => true, null, $epoch, $generation) )->serve();

        self::assertSame(2, $GLOBALS['worker_epoch_test']['calls']);
        self::assertSame('1', file_get_contents($epoch));
        @unlink($epoch);
        @unlink($generation);
    }

    /** Saved while it booted: the app holds services built from the old settings, none of it runs beside the new. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_worker_behind_a_save_answers_without_running_the_app_and_retires(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-config-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $generation = $dir . '/generation';
        file_put_contents($dir . '/epoch', '1');
        file_put_contents($generation, '2');
        $GLOBALS['worker_epoch_test'] = ['file' => $dir . '/epoch', 'calls' => 0, 'bumpAt' => 0];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        $served = 0;
        $preflight = static function () use (&$served): bool {
            $served++;

            return true;
        };
        $worker = new WorkerRuntime(
            self::appWithContainer(),
            $preflight,
            new RequestScope(),
            $dir . '/epoch',
            $generation,
            '1',
        );
        $worker->serve();

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertSame(1, $GLOBALS['worker_epoch_test']['calls']);
        self::assertSame(0, $served);
        self::assertStringContainsString('restarting', $GLOBALS['worker_epoch_test']['out'][0]);
    }

    /** Called after the change is stored: written once, at once, and not again when the request ends. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_restart_asked_during_a_request_is_written_once_at_once(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-config-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $generation = $dir . '/generation';
        file_put_contents($dir . '/epoch', '1');
        file_put_contents($generation, '1');
        $during = null;
        $preflight = static function () use (&$during, $generation): bool {
            WorkerRuntime::restartAll($generation);
            $during = file_get_contents($generation);
            usleep(1000);

            return true;
        };
        $GLOBALS['worker_epoch_test'] = [
            'file' => $dir . '/epoch',
            'calls' => 0,
            'bumpAt' => 0,
            'probe' => static fn() => file_get_contents($generation),
        ];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        ( new WorkerRuntime(
            self::appWithContainer(),
            $preflight,
            new RequestScope(),
            $dir . '/epoch',
            $generation,
        ) )->serve();

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertNotSame('1', $during, 'written at once');
        self::assertSame($during, $GLOBALS['worker_epoch_test']['seen'][0], 'one signal, no second wave');
        self::assertSame(1, $GLOBALS['worker_epoch_test']['calls'], 'the saving worker leaves after its request');
    }

    /** A change that ends after the answer (a module's schema refresh): one signal, when the request is done. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_restart_after_the_request_is_written_once_when_it_ends(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-config-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $generation = $dir . '/generation';
        putenv('WORKER_GENERATION_FILE=' . $generation);
        file_put_contents($dir . '/epoch', '1');
        file_put_contents($generation, '1');
        $during = null;
        $preflight = static function () use (&$during, $generation): bool {
            WorkerRuntime::restartAllAfterRequest();
            WorkerRuntime::restartAllAfterRequest();
            $during = file_get_contents($generation);

            return true;
        };
        $GLOBALS['worker_epoch_test'] = [
            'file' => $dir . '/epoch',
            'calls' => 0,
            'bumpAt' => 0,
            'probe' => static fn() => file_get_contents($generation),
        ];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        ( new WorkerRuntime(
            self::appWithContainer(),
            $preflight,
            new RequestScope(),
            $dir . '/epoch',
            $generation,
        ) )->serve();

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertSame('1', $during, 'not while the request still changes things');
        self::assertNotSame('1', $GLOBALS['worker_epoch_test']['seen'][0], 'written when it ends');
        self::assertSame(1, $GLOBALS['worker_epoch_test']['calls'], 'the saving worker leaves after its request');
    }

    /** The sweep's probe meets a fresh worker: answered at once, nothing of the app runs. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_fresh_worker_answers_the_sweep_probe_without_the_app(): void
    {
        $generation = sys_get_temp_dir() . '/flute-worker-generation-' . bin2hex(random_bytes(6));
        file_put_contents($generation, '1');
        $ran = 0;
        $worker = new WorkerRuntime(
            self::appWithContainer(),
            static function () use (&$ran): bool {
                $ran++;

                return true;
            },
            new RequestScope(),
            $generation . '-epoch',
            $generation,
        );
        $_SERVER['HTTP_X_FLUTE_RESTART_PROBE'] = '1';
        $_SERVER['REQUEST_METHOD'] = 'HEAD';

        ( new \ReflectionMethod($worker, 'handle') )->invoke($worker);
        @unlink($generation);

        self::assertSame(0, $ran);
        self::assertSame(204, http_response_code());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_signal_that_cannot_be_written_is_logged_and_the_worker_still_retires(): void
    {
        $log = sys_get_temp_dir() . '/flute-worker-log-' . bin2hex(random_bytes(6));
        ini_set('error_log', $log);

        WorkerRuntime::restartAll(sys_get_temp_dir() . '/flute-missing-' . bin2hex(random_bytes(6)) . '/generation');

        $logged = (string) @file_get_contents($log);
        @unlink($log);
        self::assertSame(1, substr_count($logged, 'cannot be written'));
        self::assertTrue(( new \ReflectionProperty(WorkerRuntime::class, 'retiring') )->getValue());
    }

    /** A save while a request runs elsewhere: the worker leaves after it, not after one more answered with a retry. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_worker_leaves_after_the_request_during_which_another_process_saved(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-config-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $generation = $dir . '/generation';
        file_put_contents($dir . '/epoch', '1');
        file_put_contents($generation, '1');
        $served = 0;
        $preflight = static function () use (&$served, $generation): bool {
            $served++;
            file_put_contents($generation, '2');

            return true;
        };
        $GLOBALS['worker_epoch_test'] = ['file' => $dir . '/epoch', 'calls' => 0, 'bumpAt' => 0];

        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        ( new WorkerRuntime(
            self::appWithContainer(),
            $preflight,
            new RequestScope(),
            $dir . '/epoch',
            $generation,
        ) )->serve();

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertSame(1, $GLOBALS['worker_epoch_test']['calls']);
        self::assertSame(1, $served);
    }

    /** public/index.php reads the boot value from this path before any helper exists; the worker compares against it. */
    public function test_the_generation_file_is_one_path_before_and_after_the_boot(): void
    {
        $before = getenv('WORKER_GENERATION_FILE');

        try {
            putenv('WORKER_GENERATION_FILE');
            self::assertSame('/srv/site/storage/app/worker_generation', WorkerRuntime::generationFile('/srv/site/'));
            putenv('WORKER_GENERATION_FILE=storage/app/cache-test/worker_generation');
            self::assertSame(
                '/srv/site/storage/app/cache-test/worker_generation',
                WorkerRuntime::generationFile('/srv/site'),
            );
            putenv('WORKER_GENERATION_FILE=/var/run/flute/generation');
            self::assertSame('/var/run/flute/generation', WorkerRuntime::generationFile('/srv/site/'));
        } finally {
            putenv($before === false ? 'WORKER_GENERATION_FILE' : 'WORKER_GENERATION_FILE=' . $before);
        }
    }

    public function test_the_entry_script_reads_it_without_the_autoloader(): void
    {
        $root = dirname(__DIR__, 4) . '/';
        $entry = (string) file_get_contents($root . 'public/index.php');
        self::assertSame(1, preg_match('~if \(FLUTE_WORKER\) \{\n(    require_once.*?)\n\}~s', $entry, $block));

        $code = '$basePath = ' . var_export($root, true) . ';' . $block[1] . ' echo $generationFile;';
        exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' 2>&1', $output);

        self::assertSame([WorkerRuntime::generationFile($root)], $output);
    }

    private static function appWithContainer(): App
    {
        $app = ( new ReflectionClass(App::class) )->newInstanceWithoutConstructor();
        (new ReflectionClass(App::class))
            ->getProperty('container')
            ->setValue($app, new \DI\Container());

        return $app;
    }
}
