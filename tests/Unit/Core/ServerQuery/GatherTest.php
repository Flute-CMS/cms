<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\Drivers\ValveQueryDriver;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\ServerQuery\Transport\Gather;
use Flute\Core\ServerQuery\Transport\UdpSocket;
use Flute\Tests\Support\FluteTestCase;

final class GatherTest extends FluteTestCase
{
    /** @var list<resource> */
    private array $listeners = [];

    protected function tearDown(): void
    {
        foreach ($this->listeners as $listener) {
            fclose($listener);
        }

        parent::tearDown();
    }

    public function test_silent_servers_in_one_batch_cost_one_timeout(): void
    {
        $servers = [];
        foreach ([31, 32, 33] as $id) {
            $server = new Server();
            $server->id = $id;
            $server->mod = 'quake3';
            $server->ip = '127.0.0.1';
            $server->port = $this->silentPort();
            $servers[] = $server;
        }

        $started = microtime(true);
        $results = ( new ServerQueryService() )->queryBatch($servers, 1);
        $elapsed = microtime(true) - $started;

        self::assertSame([31, 32, 33], array_keys($results));
        foreach ($results as $result) {
            self::assertFalse($result->online);
        }
        self::assertLessThan(1.8, $elapsed, 'one after another would take three seconds');
    }

    public function test_a_named_server_is_looked_up_before_the_gather_and_a_name_that_does_not_resolve_fails_alone(): void
    {
        $named = new Server();
        $named->id = 41;
        $named->mod = 'quake3';
        $named->ip = 'localhost';
        $named->port = $this->silentPort();
        $unknown = new Server();
        $unknown->id = 42;
        $unknown->mod = 'quake3';
        $unknown->ip = 'no-such-host.invalid';
        $unknown->port = 27960;

        $results = ( new ServerQueryService() )->queryBatch([$named, $unknown], 1);

        self::assertSame('no_answer', $results[41]->error);
        self::assertSame('closed', $results[42]->error);
    }

    public function test_the_valve_batch_asks_a_server_on_ipv6(): void
    {
        $listeners = [];
        $servers = [];
        foreach (['::1', '[::1]'] as $id => $ip) {
            $listener = stream_socket_server('udp://[::1]:0', $errno, $errstr, STREAM_SERVER_BIND);
            if ($listener === false) {
                self::markTestSkipped("no IPv6 loopback: {$errstr}");
            }
            $this->listeners[] = $listeners[$id] = $listener;
            $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);
            $servers[$id] = ['ip' => $ip, 'port' => $port, 'settings' => ['query_players' => false]];
        }

        ( new ValveQueryDriver() )->askAll($servers, 1);

        foreach ($listeners as $id => $listener) {
            stream_set_blocking($listener, false);
            self::assertStringContainsString(
                'Source Engine Query',
                (string) stream_socket_recvfrom($listener, 1400),
                "{$servers[$id]['ip']} was never asked",
            );
        }
    }

    public function test_a_task_waiting_on_its_socket_lets_another_answer_it(): void
    {
        $listener = $this->listener();
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);

        $results = Gather::run([
            'client' => static fn(): string => UdpSocket::open('127.0.0.1', $port, 1)->request('ping'),
            'server' => static function () use ($listener): string {
                Gather::wait([$listener], [], microtime(true) + 1);
                $payload = (string) stream_socket_recvfrom($listener, 64, 0, $peer);
                stream_socket_sendto($listener, 'pong:' . $payload, 0, (string) $peer);

                return $payload;
            },
        ], 2);

        self::assertSame(['client' => 'pong:ping', 'server' => 'ping'], $results);
    }

    public function test_a_task_that_blocks_does_not_spend_the_window_of_the_tasks_after_it(): void
    {
        $listener = $this->listener();
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);

        $results = Gather::run(
            [
                'blocking' => static function (): string {
                    usleep(500_000);

                    return 'done';
                },
                // One attempt: a retry would read the answer the first, wrongly expired attempt asked for.
                'client' => static function () use ($port): string {
                    try {
                        return UdpSocket::open('127.0.0.1', $port, 1)->request('ping', null, 1);
                    } catch (QueryFailure $e) {
                        return $e->reason;
                    }
                },
                'server' => static function () use ($listener): string {
                    Gather::wait([$listener], [], microtime(true) + 1);
                    $payload = (string) stream_socket_recvfrom($listener, 64, 0, $peer);
                    stream_socket_sendto($listener, 'pong:' . $payload, 0, (string) $peer);

                    return $payload;
                },
            ],
            0.4,
        );

        self::assertSame(['blocking' => 'done', 'client' => 'pong:ping', 'server' => 'ping'], $results);
    }

    public function test_a_task_that_runs_out_of_its_own_time_reports_its_answer(): void
    {
        $port = $this->silentPort();

        $results = Gather::run([
            'quick' => static function () use ($port): string {
                try {
                    return UdpSocket::open('127.0.0.1', $port, 0.2)->request('ping');
                } catch (QueryFailure $e) {
                    return $e->reason;
                }
            },
        ], 2);

        self::assertSame(['quick' => 'no_answer'], $results);
    }

    public function test_a_task_the_window_cuts_short_is_missing_not_failed(): void
    {
        $port = $this->silentPort();
        $started = microtime(true);

        $results = Gather::run([
            'slow' => static function () use ($port): string {
                try {
                    return UdpSocket::open('127.0.0.1', $port, 5)->request('ping');
                } catch (QueryFailure $e) {
                    return $e->reason;
                }
            },
        ], 0.3);

        self::assertSame([], $results);
        self::assertLessThan(1.0, microtime(true) - $started);
    }

    public function test_minecraft_status_is_read_over_a_non_blocking_connection(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($listener, $errstr);
        $this->listeners[] = $listener;
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);
        $json = '{"players":{"online":3,"max":20},"description":"Hi"}';

        $results = Gather::run([
            'client' => static fn() => ( new ServerQueryService() )->queryRaw('127.0.0.1', $port, 'minecraft', 1),
            'server' => static function () use ($listener, $json): bool {
                Gather::wait([$listener], [], microtime(true) + 1);
                $peer = stream_socket_accept($listener, 0);
                self::assertNotFalse($peer);
                Gather::wait([$peer], [], microtime(true) + 1);
                fread($peer, 512);
                $body = "\x00" . chr(strlen($json)) . $json;
                fwrite($peer, chr(strlen($body)) . $body);
                fclose($peer);

                return true;
            },
        ], 2);

        self::assertTrue($results['client']->online);
        self::assertSame(3, $results['client']->players);
        self::assertSame('Hi', $results['client']->hostname);
    }

    public function test_minecraft_on_a_closed_port_reads_as_closed(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($listener, $errstr);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);
        fclose($listener);

        $result = ( new ServerQueryService() )->queryRaw('127.0.0.1', $port, 'minecraft', 1);

        self::assertFalse($result->online);
        self::assertSame('closed', $result->error);
    }

    private function silentPort(): int
    {
        $name = (string) stream_socket_get_name($this->listener(), false);

        return (int) substr((string) strrchr($name, ':'), 1);
    }

    /** @return resource */
    private function listener()
    {
        $listener = stream_socket_server('udp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);
        self::assertNotFalse($listener, $errstr);
        $this->listeners[] = $listener;

        return $listener;
    }
}
