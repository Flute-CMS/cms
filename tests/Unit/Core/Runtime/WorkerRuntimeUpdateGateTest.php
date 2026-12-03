<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Runtime;

use Flute\Core\App;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;

final class WorkerRuntimeUpdateGateTest extends FluteTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_gate_runs_before_anything_autoloads(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-gate-' . bin2hex(random_bytes(6));
        mkdir($dir);
        // The generation moved too: the gate must answer before the generation check would.
        file_put_contents($dir . '/generation', '2');
        file_put_contents($dir . '/epoch', '1');
        $GLOBALS['worker_epoch_test'] = ['file' => $dir . '/epoch', 'calls' => 0, 'bumpAt' => 0];
        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        $preflight = 0;
        // No container: reset() would fail on it, and the app would answer 500.
        $app = ( new ReflectionClass(App::class) )->newInstanceWithoutConstructor();
        $worker = new WorkerRuntime(
            $app,
            static function () use (&$preflight): bool {
                $preflight++;

                return true;
            },
            new RequestScope(),
            $dir . '/epoch',
            $dir . '/generation',
            '1',
            static function (): bool {
                echo 'maintenance';

                return true;
            },
        );

        $loaded = [];
        $recorder = static function (string $class) use (&$loaded): void {
            $loaded[] = $class;
        };
        spl_autoload_register($recorder, true, true);
        $worker->serve();
        spl_autoload_unregister($recorder);

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertSame(['maintenance'], $GLOBALS['worker_epoch_test']['out']);
        self::assertSame(0, $preflight);
        self::assertSame([], $loaded, 'the refusal loads no class');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_gate_retires_worker(): void
    {
        $dir = sys_get_temp_dir() . '/flute-worker-gate-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/generation', '1');
        file_put_contents($dir . '/epoch', '1');
        $GLOBALS['worker_epoch_test'] = ['file' => $dir . '/epoch', 'calls' => 0, 'bumpAt' => 0];
        require_once __DIR__ . '/Fixtures/frankenphp_handle_request.php';

        $app = ( new ReflectionClass(App::class) )->newInstanceWithoutConstructor();
        ( new WorkerRuntime(
            $app,
            null,
            new RequestScope(),
            $dir . '/epoch',
            $dir . '/generation',
            '1',
            static fn(): bool => true,
        ) )->serve();

        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);

        self::assertSame(1, $GLOBALS['worker_epoch_test']['calls'], 'left the loop after the gated request');
    }
}
