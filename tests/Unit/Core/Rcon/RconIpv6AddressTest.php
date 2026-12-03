<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Rcon;

use Flute\Core\Rcon\Drivers\GoldSrcRconDriver;
use Flute\Core\Rcon\Drivers\RustRconDriver;
use Flute\Core\Rcon\Drivers\SourceRconDriver;
use Flute\Core\Rcon\RconDriverInterface;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class RconIpv6AddressTest extends FluteTestCase
{
    /** @return iterable<string, array{0: RconDriverInterface, 1: string, 2: string}> */
    public static function drivers(): iterable
    {
        foreach (['::1', '[::1]'] as $ip) {
            yield "source {$ip}" => [new SourceRconDriver(), 'tcp', $ip];
            yield "rust {$ip}" => [new RustRconDriver(), 'tcp', $ip];
            yield "goldsrc {$ip}" => [new GoldSrcRconDriver(), 'udp', $ip];
        }
    }

    #[DataProvider('drivers')]
    public function test_an_ipv6_literal_reaches_the_server(
        RconDriverInterface $driver,
        string $transport,
        string $ip,
    ): void {
        $server = proc_open([PHP_BINARY, '-r', <<<'PHP'
                $transport = $argv[1];
                $listener = @stream_socket_server(
                    "{$transport}://[::1]:0",
                    $errno,
                    $error,
                    $transport === 'udp' ? STREAM_SERVER_BIND : STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
                );
                if ($listener === false) {
                    echo "unavailable {$error}\n";
                    exit;
                }

                echo stream_socket_get_name($listener, false), "\n";

                if ($transport === 'udp') {
                    stream_set_timeout($listener, 2);
                    $packet = stream_socket_recvfrom($listener, 1400, 0, $peer);
                    if ($packet !== false && $peer !== null) {
                        stream_socket_sendto($listener, 'invalid challenge', 0, $peer);
                        echo $packet;
                    }
                    exit;
                }

                $peer = stream_socket_accept($listener, 2);
                if ($peer !== false) {
                    stream_set_timeout($peer, 2);
                    echo (string) fread($peer, 4096);
                    fclose($peer);
                }
                PHP, $transport], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($server);

        try {
            stream_set_timeout($pipes[1], 3);
            $address = trim((string) fgets($pipes[1]));
            if (str_starts_with($address, 'unavailable ')) {
                self::markTestSkipped($address);
            }

            self::assertMatchesRegularExpression('/^\[::1\]:[0-9]+$/', $address);
            $port = (int) substr((string) strrchr($address, ':'), 1);
            $driver->test($ip, $port, 'secret', 1);
            $sent = (string) stream_get_contents($pipes[1]);

            self::assertNotSame('', $sent, 'nothing was sent');

            if ($driver instanceof RustRconDriver) {
                self::assertStringContainsString("Host: [::1]:{$port}\r\n", $sent);
            }
        } finally {
            fclose($pipes[1]);
            proc_terminate($server);
            proc_close($server);
        }
    }
}
