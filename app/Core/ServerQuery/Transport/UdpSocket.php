<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Transport;

use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;

final class UdpSocket
{
    public const MAX_DATAGRAM = 65535;

    /** @var resource */
    private $socket;

    /** @param resource $socket */
    private function __construct(
        $socket,
        private readonly float $timeout,
    ) {
        $this->socket = $socket;
    }

    /** @throws QueryFailure */
    public static function open(string $host, int $port, float $timeout): self
    {
        $socket = @stream_socket_client('udp://' . HostLookup::bracket($host) . ':' . $port, $errno, $errstr, $timeout);

        if ($socket === false) {
            throw new QueryFailure(QueryResult::ERROR_CLOSED, "{$host}:{$port}: {$errstr}");
        }

        stream_set_blocking($socket, false);

        return new self($socket, $timeout);
    }

    /**
     * @param ?callable(string): bool $accept
     * @throws QueryFailure
     */
    public function request(string $payload, ?callable $accept = null, int $attempts = 2): string
    {
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $this->send($payload);
            $deadline = microtime(true) + ( $this->timeout / $attempts );

            while (( $packet = $this->read($deadline) ) !== null) {
                if ($accept === null || $accept($packet)) {
                    return $packet;
                }
            }
        }

        throw new QueryFailure(QueryResult::ERROR_NO_ANSWER);
    }

    /**
     * `$quiet` > 0 also stops once no datagram followed the last one for that many seconds.
     *
     * @param callable(list<string>): bool $complete
     * @return list<string> what arrived, possibly incomplete
     * @throws QueryFailure when nothing arrived
     */
    public function collect(string $payload, callable $complete, int $maxPackets = 64, float $quiet = 0): array
    {
        $this->send($payload);
        $deadline = microtime(true) + $this->timeout;
        $packets = [];

        while (count($packets) < $maxPackets && ( $packet = $this->read($deadline) ) !== null) {
            $packets[] = $packet;
            if ($quiet > 0) {
                $deadline = min($deadline, microtime(true) + $quiet);
            }
            if ($complete($packets)) {
                break;
            }
        }

        if ($packets === []) {
            throw new QueryFailure(QueryResult::ERROR_NO_ANSWER);
        }

        return $packets;
    }

    /** @throws QueryFailure */
    public function send(string $payload): void
    {
        if (@fwrite($this->socket, $payload) !== strlen($payload)) {
            throw new QueryFailure(QueryResult::ERROR_CLOSED, 'send failed');
        }
    }

    /**
     * @throws QueryFailure when the port answered with ICMP unreachable
     */
    public function read(float $deadline): ?string
    {
        if ($deadline <= microtime(true) || Gather::wait([$this->socket], [], $deadline)[0] === []) {
            return null;
        }

        $data = @fread($this->socket, self::MAX_DATAGRAM);

        // Readable but empty: the kernel delivered the ICMP "port unreachable" as a socket error.
        if ($data === false || $data === '') {
            throw new QueryFailure(QueryResult::ERROR_CLOSED);
        }

        return $data;
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
