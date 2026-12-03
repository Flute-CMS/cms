<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Rcon;

use Flute\Core\Rcon\Drivers\RustRconDriver;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

final class RustRconDriverTest extends FluteTestCase
{
    public function test_masked_server_frame_is_unmasked(): void
    {
        $payload = '{"Identifier":1,"Message":"ok"}';
        $mask = "\x11\x22\x33\x44";
        $masked = $payload ^ substr(str_repeat($mask, 10), 0, strlen($payload));

        self::assertSame($payload, $this->readFrame("\x81" . chr(0x80 | strlen($payload)) . $mask . $masked));
    }

    private function readFrame(string $bytes): ?string
    {
        [$server, $client] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($server, $bytes);
        fclose($server);
        stream_set_timeout($client, 1);

        try {
            return ( new ReflectionMethod(RustRconDriver::class, 'readWebSocketFrame') )->invoke(
                new RustRconDriver(),
                $client,
            );
        } finally {
            fclose($client);
        }
    }
}
