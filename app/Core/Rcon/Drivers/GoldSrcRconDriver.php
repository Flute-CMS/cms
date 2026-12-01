<?php

declare(strict_types = 1);

namespace Flute\Core\Rcon\Drivers;

use Flute\Core\Rcon\Concerns\WritesFully;
use Flute\Core\Rcon\RconDriverInterface;
use Flute\Core\ServerQuery\Transport\HostLookup;
use RuntimeException;

/**
 * GoldSrc / Xash3D RCON driver (UDP challenge-based protocol).
 *
 * Half-Life 1 engine games — Counter-Strike 1.6, Day of Defeat, TFC, etc. —
 * do NOT speak the Source TCP RCON protocol. Their RCON is a connectionless
 * UDP exchange: request a challenge, then send the command signed with it.
 *
 * @link https://developer.valvesoftware.com/wiki/Server_queries
 */
class GoldSrcRconDriver implements RconDriverInterface
{
    use WritesFully;

    private const HEADER = "\xFF\xFF\xFF\xFF";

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
            $challenge = $this->getChallenge($socket);
            $response = $this->rcon($socket, $challenge, $password, $command, $timeout);

            if (stripos($response, 'Bad rcon_password') !== false) {
                throw new RuntimeException('RCON auth failed: invalid password');
            }

            return $response;
        } finally {
            fclose($socket);
        }
    }

    public function test(string $ip, int $port, #[\SensitiveParameter] string $password, int $timeout = 3): bool
    {
        try {
            $socket = $this->connect($ip, $port, $timeout);

            try {
                $challenge = $this->getChallenge($socket);
                $response = $this->rcon($socket, $challenge, $password, 'echo flute_rcon_test', $timeout);

                return $response !== '' && stripos($response, 'Bad rcon_password') === false;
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
        $socket = @fsockopen('udp://' . HostLookup::bracket($ip), $port, $errno, $errstr, $timeout);

        if (!$socket) {
            throw new RuntimeException("RCON connection failed to {$ip}:{$port}: {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, $timeout);

        return $socket;
    }

    /**
     * @param resource $socket
     */
    private function getChallenge($socket): string
    {
        $this->send($socket, 'challenge rcon');

        $response = $this->receive($socket);

        if ($response === null || !preg_match('/challenge rcon (-?\d+)/', $response, $matches)) {
            throw new RuntimeException(
                'RCON failed: no challenge from server (host reachable but not answering GoldSrc RCON)',
            );
        }

        return $matches[1];
    }

    /**
     * @param resource $socket
     */
    private function rcon(
        $socket,
        string $challenge,
        #[\SensitiveParameter]
        string $password,
        string $command,
        int $timeout,
    ): string {
        $this->send($socket, sprintf('rcon %s "%s" %s', $challenge, $password, $command));

        $output = $this->receive($socket);

        if ($output === null) {
            throw new RuntimeException(
                'RCON failed: no reply to command (server silently dropped it — check that RCON is enabled and this IP is allowed)',
            );
        }

        $deadline = microtime(true) + $timeout;

        while (
            microtime(true) < $deadline
            && strlen($output) < self::MAX_OUTPUT_BYTES
            && ( $chunk = $this->receive($socket) ) !== null
        ) {
            $output .= $chunk;
        }

        return trim(str_replace("\x00", '', $output));
    }

    /**
     * @param resource $socket
     */
    private function send($socket, string $payload): void
    {
        $this->writeAll($socket, self::HEADER . $payload . "\n");
    }

    /**
     * @param resource $socket
     */
    private function receive($socket): ?string
    {
        $data = fread($socket, 4096);

        if ($data === false || $data === '') {
            return null;
        }

        if (strncmp($data, self::HEADER, 4) === 0) {
            $data = substr($data, 4);

            if (isset($data[0]) && ( $data[0] === 'l' || $data[0] === 'n' )) {
                $data = substr($data, 1);
            }
        }

        return $data;
    }
}
