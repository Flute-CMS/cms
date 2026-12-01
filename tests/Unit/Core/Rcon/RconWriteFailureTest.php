<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Rcon;

use Flute\Core\Rcon\Drivers\GoldSrcRconDriver;
use Flute\Core\Rcon\Drivers\RustRconDriver;
use Flute\Core\Rcon\Drivers\SourceRconDriver;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;

final class RconWriteFailureTest extends FluteTestCase
{
    /** @return iterable<string, array{class-string, string, list<mixed>}> */
    public static function writers(): iterable
    {
        yield 'source' => [SourceRconDriver::class, 'writePacket', [2, 2, 'say hi']];
        yield 'goldsrc' => [GoldSrcRconDriver::class, 'send', ['rcon x "p" say hi']];
        yield 'rust' => [RustRconDriver::class, 'sendWebSocketFrame', ['{"Message":"say hi"}']];
    }

    /** @param list<mixed> $args */
    #[DataProvider('writers')]
    public function test_a_command_that_cannot_be_written_fails_instead_of_reading_as_sent(
        string $driver,
        string $method,
        array $args,
    ): void {
        $socket = fopen('php://memory', 'r');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('RCON write failed');

        ( new ReflectionMethod($driver, $method) )->invoke(new $driver(), $socket, ...$args);
    }

    public function test_a_full_write_goes_through(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertIsArray($pair);
        [$server, $client] = $pair;

        ( new ReflectionMethod(GoldSrcRconDriver::class, 'send') )->invoke(new GoldSrcRconDriver(), $client, 'status');
        fclose($client);

        self::assertSame("\xFF\xFF\xFF\xFFstatus\n", stream_get_contents($server));
    }
}
