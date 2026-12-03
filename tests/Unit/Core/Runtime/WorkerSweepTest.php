<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Runtime;

use Flute\Core\Runtime\WorkerSweep;
use Flute\Tests\Support\FluteTestCase;

final class WorkerSweepTest extends FluteTestCase
{
    private const FIXTURE_TIMEOUT_MS = 3000;

    public function test_the_probes_go_only_to_the_configured_listener_and_the_site_address(): void
    {
        putenv(WorkerSweep::LISTEN_ENV . '=http://127.0.0.1:8116');

        try {
            self::assertSame(
                [
                    ['http://127.0.0.1:8116/', true],
                    ['https://site.test/',     false],
                ],
                WorkerSweep::targets('https://site.test'),
            );
            putenv(WorkerSweep::LISTEN_ENV . '=https://site.test:8443');
            self::assertSame([['https://site.test:8443/', false]], WorkerSweep::targets(''), 'checked off loopback');
            putenv(WorkerSweep::LISTEN_ENV . '=https://127.example.test');
            self::assertSame([['https://127.example.test/', false]], WorkerSweep::targets(''), 'a name is no loopback');
            putenv(WorkerSweep::LISTEN_ENV . '=http://user@other.test/');
            self::assertSame([], WorkerSweep::targets('https://user@other.test/'));
        } finally {
            putenv(WorkerSweep::LISTEN_ENV);
        }
    }

    public function test_every_stale_worker_is_spent_and_the_sweep_stops_on_a_round_without_one(): void
    {
        [$port, $counter, $generation, $stop] = self::server(['STALE_WORKERS' => '20']);

        try {
            self::assertSame(20, WorkerSweep::run(
                'http://127.0.0.1:' . $port . '/',
                $generation,
                firstTimeoutMs: self::FIXTURE_TIMEOUT_MS,
                roundTimeoutMs: self::FIXTURE_TIMEOUT_MS,
            ));
            self::assertLessThanOrEqual(3 * 16, (int) file_get_contents($counter), 'stops after the first quiet round');
        } finally {
            $stop();
        }
    }

    public function test_a_server_without_the_marker_is_not_taken_for_this_pool_and_the_next_target_is_tried(): void
    {
        [$foreign, , , $stopForeign] = self::server(['STALE_WORKERS' => '0', 'FOREIGN' => '1']);
        [$own, , $generation, $stopOwn] = self::server(['STALE_WORKERS' => '5']);
        putenv(WorkerSweep::LISTEN_ENV . '=http://127.0.0.1:' . $foreign);

        try {
            self::assertNull(WorkerSweep::run(
                'http://127.0.0.1:' . $foreign . '/',
                $generation,
                firstTimeoutMs: self::FIXTURE_TIMEOUT_MS,
            ));
            self::assertSame(5, WorkerSweep::sweep(
                'http://127.0.0.1:' . $own,
                $generation,
                timeoutMs: self::FIXTURE_TIMEOUT_MS,
            ));
        } finally {
            putenv(WorkerSweep::LISTEN_ENV);
            $stopForeign();
            $stopOwn();
        }
    }

    public function test_an_unreachable_server_ends_the_sweep_at_once(): void
    {
        $started = microtime(true);

        self::assertNull(WorkerSweep::run('http://127.0.0.1:' . self::freePort() . '/', '/nonexistent'));
        self::assertLessThan(1.0, microtime(true) - $started);
    }

    public function test_probes_queued_behind_a_busy_worker_are_unknown_and_cost_one_timeout_for_every_target(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) stream_socket_get_name($socket, false), 10);
        putenv(WorkerSweep::LISTEN_ENV . '=http://127.0.0.1:' . $port);
        $started = microtime(true);

        try {
            self::assertNull(WorkerSweep::sweep('http://127.0.0.1:' . $port, '/nonexistent'));
            self::assertLessThan(0.4, microtime(true) - $started, 'the site address gets no second 250 ms');
        } finally {
            putenv(WorkerSweep::LISTEN_ENV);
            fclose($socket);
        }
    }

    /** @param array<string, string> $env @return array{0: int, 1: string, 2: string, 3: \Closure(): void} */
    private static function server(array $env): array
    {
        $counter = (string) tempnam(sys_get_temp_dir(), 'flute-sweep-');
        $generation = $counter . '-generation';
        file_put_contents($counter, '0');
        file_put_contents($generation, (string) hrtime(true));
        $port = self::freePort();
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/Fixtures/stale-workers.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['STALE_COUNTER' => $counter, 'STALE_GENERATION' => $generation] + $env + getenv(),
        );
        self::waitFor($port);

        return [
            $port,
            $counter,
            $generation,
            static function () use ($server, $counter, $generation): void {
                proc_terminate($server);
                proc_close($server);
                @unlink($counter);
                @unlink($generation);
            },
        ];
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(
            (string) stream_socket_get_name($socket, false),
            strrpos((string) stream_socket_get_name($socket, false), ':') + 1,
        );
        fclose($socket);

        return $port;
    }

    private static function waitFor(int $port): void
    {
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
    }
}
