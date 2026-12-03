<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\ByteReader;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\Gather;
use Flute\Core\ServerQuery\Transport\HostLookup;

/**
 * The full player list needs Query (GameSpy 4) on the admin-set query port (`enable-query=true`).
 *
 * @link https://minecraft.wiki/w/Java_Edition_protocol/Server_List_Ping
 */
class MinecraftJavaQueryDriver implements QueryDriverInterface
{
    /** The declared length is server-controlled: cap it so a hostile server cannot make us buffer without bound. */
    private const MAX_JSON_BYTES = 1048576;

    private const DEFAULT_PORT = 25565;

    private const EMPTY_UUID = '00000000-0000-0000-0000-000000000000';

    /**
     * Settings `resolved_address` (and `srv_host`/`srv_port`): the lookups a batch already made; the handshake
     * still carries the name.
     */
    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        if (isset($settings['resolved_address']) && is_string($settings['resolved_address'])) {
            $host = is_string($settings['srv_host'] ?? null) ? $settings['srv_host'] : $ip;
            $port = is_int($settings['srv_port'] ?? null) ? $settings['srv_port'] : $port;
            $address = $settings['resolved_address'];
        } else {
            [$host, $port] = $this->resolveSrv($ip, $port);
            $address = $host;
        }

        try {
            $result = self::parseStatus($this->status($host, $address, $port, $timeout));
        } catch (QueryFailure $e) {
            // A pre-1.7 server answers the modern handshake with a legacy kick packet, which reads as garbage.
            if ($e->reason !== QueryResult::ERROR_WRONG_PROTOCOL) {
                throw $e;
            }

            $result = self::parseLegacy($this->legacy($address, $port, $timeout));
        }

        if (!empty($settings['query_port']) && $result->players > count($result->playersData)) {
            $this->addQueryPlayers($result, $address, (int) $settings['query_port'], $timeout);
        }

        return $result;
    }

    /** The SRV name looked up for this address, or null when the address is used as given. */
    public static function srvName(string $host, int $port): ?string
    {
        return $port !== self::DEFAULT_PORT || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false
            ? null
            : '_minecraft._tcp.' . $host;
    }

    /** @param array<array-key, mixed> $data status JSON */
    public static function parseStatus(array $data): QueryResult
    {
        $result = new QueryResult();
        $result->online = true;
        $result->game = 'minecraft';
        $result->players = (int) ( $data['players']['online'] ?? 0 );
        $result->maxPlayers = (int) ( $data['players']['max'] ?? 0 );
        $result->version = isset($data['version']['name']) ? GameText::strip((string) $data['version']['name']) : null;
        $result->hostname = GameText::strip(self::chatText($data['description'] ?? ''));

        foreach (is_array($data['players']['sample'] ?? null) ? $data['players']['sample'] : [] as $player) {
            $name = is_array($player) ? GameText::strip((string) ( $player['name'] ?? '' )) : '';

            // Servers put MOTD-like lines in the sample under the zero UUID.
            if ($name === '' || ( $player['id'] ?? '' ) === self::EMPTY_UUID) {
                continue;
            }

            $result->playersData[] = ['name' => $name, 'score' => 0, 'time' => 0.0];
        }

        unset($data['favicon']);
        $result->additional = $data;

        return $result;
    }

    /**
     * Kick-packet answer of the legacy ping: `§1\0protocol\0version\0motd\0online\0max` (1.4+),
     * or `motd§online§max` (Beta 1.8 – 1.3).
     */
    public static function parseLegacy(string $packet): QueryResult
    {
        if (strlen($packet) < 3 || $packet[0] !== "\xFF") {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $text = (string) mb_convert_encoding(substr($packet, 3), 'UTF-8', 'UTF-16BE');
        $fields = str_starts_with($text, "§1\x00") ? explode("\x00", $text) : null;

        $result = new QueryResult();
        $result->online = true;
        $result->game = 'minecraft';

        if ($fields !== null && count($fields) >= 6) {
            $result->version = $fields[2];
            $result->hostname = GameText::strip($fields[3]);
            $result->players = (int) $fields[4];
            $result->maxPlayers = (int) $fields[5];

            return $result;
        }

        $parts = explode('§', $text);
        if (count($parts) < 3) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result->maxPlayers = (int) array_pop($parts);
        $result->players = (int) array_pop($parts);
        $result->hostname = GameText::strip(implode('§', $parts));

        return $result;
    }

    public static function chatText(mixed $component, int $depth = 0): string
    {
        if (is_string($component)) {
            return $component;
        }

        if (!is_array($component) || $depth > 16) {
            return '';
        }

        if (array_is_list($component)) {
            return implode('', array_map(static fn($c): string => self::chatText($c, $depth + 1), $component));
        }

        $text = (string) ( $component['text'] ?? $component['translate'] ?? '' );

        foreach (is_array($component['extra'] ?? null) ? $component['extra'] : [] as $child) {
            $text .= self::chatText($child, $depth + 1);
        }

        return $text;
    }

    /** @return array<array-key, mixed> */
    private function status(string $host, string $address, int $port, int $timeout): array
    {
        $socket = $this->connect($address, $port, $timeout);

        try {
            $handshake =
                "\x00" . $this->varInt(-1) . $this->varInt(strlen($host)) . $host . pack('n', $port) . $this->varInt(1);
            @fwrite($socket, $this->varInt(strlen($handshake)) . $handshake . "\x01\x00");

            $deadline = microtime(true) + $timeout;
            $this->readVarInt($socket, $deadline);

            if ($this->readVarInt($socket, $deadline) !== 0) {
                throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
            }

            $length = $this->readVarInt($socket, $deadline);
            if ($length < 2 || $length > self::MAX_JSON_BYTES) {
                throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
            }

            $data = json_decode($this->readExactly($socket, $length, $deadline), true);
            if (!is_array($data)) {
                throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
            }

            return $data;
        } finally {
            fclose($socket);
        }
    }

    private function legacy(string $host, int $port, int $timeout): string
    {
        $socket = $this->connect($host, $port, $timeout);

        try {
            @fwrite($socket, "\xFE\x01");
            $deadline = microtime(true) + $timeout;
            $header = $this->readExactly($socket, 3, $deadline);
            $chars = ( new ByteReader(substr($header, 1, 2)) )->uint16be();

            return $header . $this->readExactly($socket, min($chars * 2, 4096), $deadline);
        } finally {
            fclose($socket);
        }
    }

    private function addQueryPlayers(QueryResult $result, string $host, int $queryPort, int $timeout): void
    {
        try {
            $full = ( new GameSpy3QueryDriver() )->query($host, $queryPort, $timeout, ['gamespy_challenge' => true]);
        } catch (QueryFailure) {
            return;
        }

        if ($full->playersData !== []) {
            $result->playersData = $full->playersData;
        }
    }

    /** @return array{0: string, 1: int} */
    private function resolveSrv(string $host, int $port): array
    {
        $srv = self::srvName($host, $port);
        if ($srv === null) {
            return [$host, $port];
        }

        return ( new HostLookup() )->srv($srv) ?? [$host, $port];
    }

    /**
     * Connects without blocking, so a batch waits on every server's handshake at once.
     *
     * @return resource
     */
    private function connect(string $host, int $port, int $timeout)
    {
        $socket = @stream_socket_client(
            'tcp://' . HostLookup::bracket($host) . ":{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT,
        );

        if ($socket === false) {
            throw new QueryFailure(
                $errno === 110 || $errno === 60 || $errno === 0
                    ? QueryResult::ERROR_NO_ANSWER
                    : QueryResult::ERROR_CLOSED,
                $errstr,
            );
        }

        stream_set_blocking($socket, false);

        if (Gather::wait([], [$socket], microtime(true) + $timeout)[1] === []) {
            fclose($socket);

            throw new QueryFailure(QueryResult::ERROR_NO_ANSWER);
        }

        // Writable without a peer: the connection was refused.
        if (@stream_socket_get_name($socket, true) === false) {
            fclose($socket);

            throw new QueryFailure(QueryResult::ERROR_CLOSED);
        }

        return $socket;
    }

    /**
     * The deadline bounds a slow-drip host across all reads.
     *
     * @param resource $socket
     */
    private function readExactly($socket, int $length, float $deadline): string
    {
        $data = '';

        while (( $missing = $length - strlen($data) ) > 0) {
            if (microtime(true) >= $deadline || Gather::wait([$socket], [], $deadline)[0] === []) {
                throw new QueryFailure(QueryResult::ERROR_NO_ANSWER);
            }

            $chunk = @fread($socket, min($missing, 8192));

            if ($chunk === false || $chunk === '' && feof($socket)) {
                throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
            }

            $data .= $chunk;
        }

        return $data;
    }

    /**
     * Lengths and packet ids only, which are never negative.
     *
     * @param resource $socket
     * @phpstan-impure
     */
    private function readVarInt($socket, float $deadline): int
    {
        $value = 0;

        for ($shift = 0; $shift < 35; $shift += 7) {
            $byte = ord($this->readExactly($socket, 1, $deadline));
            $value += ( $byte & 0x7F ) << $shift;

            if ($byte < 0x80) {
                return $value;
            }
        }

        throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
    }

    private function varInt(int $value): string
    {
        $value &= 0xFFFFFFFF;
        $out = '';

        do {
            $byte = $value & 0x7F;
            $value >>= 7;
            $out .= chr($value !== 0 ? $byte | 0x80 : $byte);
        } while ($value !== 0);

        return $out;
    }
}
