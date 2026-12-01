<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\ByteReader;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * @link https://wiki.bedrock.dev/servers/raknet
 */
class MinecraftBedrockQueryDriver implements QueryDriverInterface
{
    private const RAKNET_MAGIC = "\x00\xFF\xFF\x00\xFE\xFE\xFE\xFE\xFD\xFD\xFD\xFD\x12\x34\x56\x78";

    private const UNCONNECTED_PING = "\x01";

    private const UNCONNECTED_PONG = "\x1C";

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $ping =
            self::UNCONNECTED_PING
            . pack('J', (int) ( microtime(true) * 1000 ))
            . self::RAKNET_MAGIC
            . pack('J', random_int(1, PHP_INT_MAX));
        $pong = UdpSocket::open($ip, $port, $timeout)->request($ping, static fn(string $p): bool => str_starts_with(
            $p,
            self::UNCONNECTED_PONG,
        ));

        return self::parsePong($pong);
    }

    /**
     * Pong: id, time (8), server GUID (8), magic (16), then a length-prefixed
     * `Edition;MOTD;Protocol;Version;Players;Max;ServerID;Level;Gamemode;GamemodeNum;PortV4;PortV6;` string.
     */
    public static function parsePong(string $pong): QueryResult
    {
        $reader = new ByteReader($pong);
        $reader->skip(33);
        $parts = explode(';', $reader->bytes($reader->uint16be()));

        if (count($parts) < 6) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result = new QueryResult();
        $result->online = true;
        $result->game = 'minecraft_bedrock';
        $result->hostname = GameText::strip($parts[1]);
        $result->version = $parts[3];
        $result->players = (int) $parts[4];
        $result->maxPlayers = (int) $parts[5];
        $result->map = isset($parts[7]) && $parts[7] !== '' ? GameText::strip($parts[7]) : null;
        $result->mode = $parts[8] ?? null;
        $result->additional = [
            'edition' => $parts[0],
            'protocol_version' => (int) $parts[2],
            'server_id' => $parts[6] ?? null,
            'gamemode_numeric' => (int) ( $parts[9] ?? 0 ),
            'port_ipv4' => (int) ( $parts[10] ?? 0 ),
            'port_ipv6' => (int) ( $parts[11] ?? 0 ),
        ];

        return $result;
    }
}
