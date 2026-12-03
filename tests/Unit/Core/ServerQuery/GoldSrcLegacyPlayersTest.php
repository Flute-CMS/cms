<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\Drivers\ValveQueryDriver;
use PHPUnit\Framework\TestCase;

/** A protected GoldSrc server drops A2S_PLAYER and answers only the text-era "players" query. */
final class GoldSrcLegacyPlayersTest extends TestCase
{
    /** @var resource|null */
    private $process = null;

    private int $port = 0;

    protected function setUp(): void
    {
        $script = <<<'PHP'
            $s = stream_socket_server('udp://127.0.0.1:0', $e, $m, STREAM_SERVER_BIND);
            fwrite(STDOUT, explode(':', stream_socket_get_name($s, false))[1] . "\n");
            fflush(STDOUT);
            $info = "\xFF\xFF\xFF\xFFI\x30Box\0de_dust2\0cstrike\0CS\0\x0A\0\x02\x20\0dl\0\0\x01";
            $list = "\xFF\xFF\xFF\xFFD\x02\0Alice\0\x05\0\0\0\0\0\x20\x42\x01Bob\0\x03\0\0\0\0\0\x20\x42";
            for ($i = 0; $i < 20; $i++) {
                $packet = stream_socket_recvfrom($s, 1500, 0, $peer);
                if (str_starts_with($packet, "\xFF\xFF\xFF\xFFT")) {
                    stream_socket_sendto($s, $info, 0, $peer);
                } elseif ($packet === "\xFF\xFF\xFF\xFFplayers") {
                    stream_socket_sendto($s, $list, 0, $peer);
                }
            }
            PHP;

        $this->process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes);
        $this->port = (int) fgets($pipes[1]);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }

    public function test_one_server_reads_the_list_from_the_legacy_query(): void
    {
        $result = ( new ValveQueryDriver() )->query('127.0.0.1', $this->port, 1);

        self::assertSame(['Alice', 'Bob'], array_column($result->playersData, 'name'));
    }

    public function test_a_batch_reads_the_list_from_the_legacy_query(): void
    {
        $results = ( new ValveQueryDriver() )->askAll(['a' => ['ip' => '127.0.0.1', 'port' => $this->port]], 1);

        self::assertSame(['Alice', 'Bob'], array_column($results['a']->playersData, 'name'));
    }
}
