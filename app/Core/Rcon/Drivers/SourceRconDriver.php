<?php

declare(strict_types = 1);

namespace Flute\Core\Rcon\Drivers;

use Flute\Core\Rcon\Concerns\WritesFully;
use Flute\Core\Rcon\RconDriverInterface;
use Flute\Core\ServerQuery\Transport\HostLookup;
use RuntimeException;

/**
 * Source RCON Protocol driver.
 *
 * Works with all Source engine games (CS2, CS:GO, CSS, TF2, etc.)
 * and Minecraft Java Edition (same TCP RCON protocol).
 *
 * @link https://developer.valvesoftware.com/wiki/Source_RCON_Protocol
 * @link https://minecraft.wiki/w/RCON
 */
class SourceRconDriver implements RconDriverInterface
{
    use WritesFully;

    private const SERVERDATA_AUTH = 3;

    private const SERVERDATA_EXECCOMMAND = 2;

    private const SERVERDATA_RESPONSE_VALUE = 0;

    private const MAX_PAYLOAD_SIZE = 4096;

    private const MAX_OUTPUT_BYTES = 1_048_576;

    public function execute(
        string $ip,
        int $port,
        #[\SensitiveParameter]
        string $password,
        string $command,
        int $timeout = 3,
    ): string {
        $socket = $this->connect($ip, $port, $timeout);

        try {
            $this->authenticate($socket, $password);

            return $this->sendCommand($socket, $command, $timeout);
        } finally {
            fclose($socket);
        }
    }

    public function test(string $ip, int $port, #[\SensitiveParameter] string $password, int $timeout = 3): bool
    {
        try {
            $socket = $this->connect($ip, $port, $timeout);

            try {
                $this->authenticate($socket, $password);

                return true;
            } finally {
                fclose($socket);
            }
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * @return resource
     */
    private function connect(string $ip, int $port, int $timeout)
    {
        $socket = @fsockopen('tcp://' . HostLookup::bracket($ip), $port, $errno, $errstr, $timeout);

        if (!$socket) {
            throw new RuntimeException("RCON connection failed to {$ip}:{$port}: {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, $timeout);

        return $socket;
    }

    /**
     * @param resource $socket
     */
    private function authenticate($socket, #[\SensitiveParameter] string $password): void
    {
        $requestId = 1;

        $this->writePacket($socket, $requestId, self::SERVERDATA_AUTH, $password);

        // Some servers send an empty RESPONSE_VALUE before AUTH_RESPONSE
        $response = $this->readPacket($socket);

        if ($response === null) {
            throw new RuntimeException('RCON auth failed: no response from server');
        }

        if ($response['type'] === self::SERVERDATA_RESPONSE_VALUE) {
            $response = $this->readPacket($socket);

            if ($response === null) {
                throw new RuntimeException('RCON auth failed: no auth response from server');
            }
        }

        if ($response['id'] === -1) {
            throw new RuntimeException('RCON auth failed: invalid password');
        }
    }

    /**
     * @param resource $socket
     */
    private function sendCommand($socket, string $command, int $timeout): string
    {
        $commandId = 2;
        $endMarker = 3;

        $this->writePacket($socket, $commandId, self::SERVERDATA_EXECCOMMAND, $command);

        $this->writePacket($socket, $endMarker, self::SERVERDATA_RESPONSE_VALUE, '');

        $output = '';
        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline && strlen($output) < self::MAX_OUTPUT_BYTES) {
            $response = $this->readPacket($socket);

            if ($response === null) {
                break;
            }

            if ($response['id'] === $endMarker) {
                break;
            }

            if ($response['id'] === $commandId) {
                $output .= $response['body'];
            }
        }

        return $output;
    }

    /**
     * @param resource $socket
     */
    private function writePacket($socket, int $id, int $type, string $body): void
    {
        $payload = pack('VV', $id, $type) . $body . "\x00\x00";
        $packet = pack('V', strlen($payload)) . $payload;

        $this->writeAll($socket, $packet);
    }

    /**
     * @param resource $socket
     * @return array{id: int, type: int, body: string}|null
     */
    private function readPacket($socket): ?array
    {
        // Read packet size (4 bytes, int32 LE)
        $sizeData = $this->readExact($socket, 4);

        if ($sizeData === null) {
            return null;
        }

        $size = $this->uint32($sizeData);

        if ($size < 10 || $size > ( self::MAX_PAYLOAD_SIZE + 10 )) {
            return null;
        }

        $data = $this->readExact($socket, $size);

        if ($data === null) {
            return null;
        }

        $id = $this->uint32(substr($data, 0, 4));

        if ($id >= 0x80000000) {
            $id -= 0x100000000;
        }

        $type = $this->uint32(substr($data, 4, 4));
        $body = substr($data, 8, -2); // Strip two null terminators

        return [
            'id' => $id,
            'type' => $type,
            'body' => $body,
        ];
    }

    /**
     * @param resource $socket
     */
    private function readExact($socket, int $length): ?string
    {
        $data = '';
        $remaining = $length;

        while ($remaining > 0) {
            $chunk = fread($socket, $remaining);

            if ($chunk === false || $chunk === '') {
                return null;
            }

            $data .= $chunk;
            $remaining -= strlen($chunk);
        }

        return $data;
    }

    private function uint32(string $bytes): int
    {
        $unpacked = unpack('V', $bytes);

        if ($unpacked === false) {
            throw new RuntimeException('RCON packet is truncated');
        }

        return $unpacked[1];
    }
}
