<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\Drivers\Valve\A2SInfoParser;
use Flute\Core\ServerQuery\Drivers\Valve\A2SResultMapper;
use PHPUnit\Framework\TestCase;

/**
 * Characterization tests for the pure A2S payload parser.
 *
 * Fixtures are byte strings matching the Valve wire format; no sockets are
 * involved. These lock in the parsing behavior that was previously private
 * inside ValveQueryDriver and only exercised over real UDP.
 *
 * @link https://developer.valvesoftware.com/wiki/Server_queries
 */
final class A2SInfoParserTest extends TestCase
{
    private A2SInfoParser $parser;

    protected function setUp(): void
    {
        $this->parser = new A2SInfoParser();
    }

    public function test_parse_packet_strips_single_header_and_returns_type(): void
    {
        $raw = "\xFF\xFF\xFF\xFF" . chr(A2SInfoParser::RESPONSE_INFO_SOURCE) . 'payload';

        [$type, $payload] = $this->parser->parsePacket($raw);

        self::assertSame(A2SInfoParser::RESPONSE_INFO_SOURCE, $type);
        self::assertSame('payload', $payload);
    }

    public function test_parse_packet_handles_split_header_using_first_byte(): void
    {
        // Split datagrams do not carry the single-packet header, so the first
        // byte is treated as the type and everything after it is payload.
        $raw = "\xFF\xFF\xFF\xFErest-of-split-packet";

        [$type, $payload] = $this->parser->parsePacket($raw);

        self::assertSame(0xFF, $type);
        self::assertSame("\xFF\xFF\xFErest-of-split-packet", $payload);
    }

    public function test_parse_packet_rejects_too_short_input(): void
    {
        self::assertSame([null, ''], $this->parser->parsePacket(''));
        self::assertSame([null, ''], $this->parser->parsePacket("\xFF\xFF\xFF\xFF"));
    }

    public function test_parse_source_info_decodes_full_payload(): void
    {
        $payload =
            chr(17) // protocol
            . "My Server\x00"
            . "de_dust2\x00" // map
            . "csgo\x00" // folder
            . "Counter-Strike\x00" // description
            . pack('v', 730) // app_id
            . chr(5) // players
            . chr(16) // max_players
            . chr(2) // bots
            . 'd' // server_type
            . 'l' // platform
            . chr(0) // password
            . chr(1) // vac
            . "1.0.0.0\x00" // version
            . chr(0x00); // EDF: none

        $info = $this->parser->parseSourceInfo($payload);

        self::assertNotNull($info);
        self::assertSame(17, $info['protocol']);
        self::assertSame('My Server', $info['hostname']);
        self::assertSame('de_dust2', $info['map']);
        self::assertSame('csgo', $info['folder']);
        self::assertSame('Counter-Strike', $info['description']);
        self::assertSame(730, $info['app_id']);
        self::assertSame(5, $info['players']);
        self::assertSame(16, $info['max_players']);
        self::assertSame(2, $info['bots']);
        self::assertSame('d', $info['server_type']);
        self::assertSame('l', $info['platform']);
        self::assertSame(0, $info['password']);
        self::assertSame(1, $info['vac']);
        self::assertSame('1.0.0.0', $info['version']);
    }

    public function test_parse_source_info_reads_extra_data_flags(): void
    {
        $payload =
            chr(17)
            . "Srv\x00"
            . "map\x00"
            . "csgo\x00"
            . "desc\x00"
            . pack('v', 730)
            . chr(0) // players
            . chr(64) // max_players
            . chr(0) // bots
            . 'd'
            . 'l'
            . chr(0) // password
            . chr(1) // vac
            . "ver\x00" // version
            . chr(0x80 | 0x20) // EDF: game_port + keywords
            . pack('v', 27015) // game_port
            . "comp,trusted\x00"; // keywords

        $info = $this->parser->parseSourceInfo($payload);

        self::assertNotNull($info);
        self::assertSame(27015, $info['game_port']);
        self::assertSame('comp,trusted', $info['keywords']);
    }

    public function test_parse_source_info_returns_null_on_empty(): void
    {
        self::assertNull($this->parser->parseSourceInfo(''));
    }

    public function test_parse_goldsrc_info_decodes_full_payload(): void
    {
        $payload =
            "192.168.0.1:27015\x00" // address
            . "GoldSrc Server\x00" // hostname
            . "de_dust\x00" // map
            . "cstrike\x00" // folder
            . "Counter-Strike\x00" // description
            . chr(7) // players
            . chr(32) // max_players
            . chr(48) // protocol
            . 'd' // server_type
            . 'l' // platform
            . chr(0) // password
            . chr(0) // is_mod (no)
            . chr(1) // vac
            . chr(3); // bots

        $info = $this->parser->parseGoldSrcInfo($payload);

        self::assertNotNull($info);
        self::assertSame('192.168.0.1:27015', $info['address']);
        self::assertSame('GoldSrc Server', $info['hostname']);
        self::assertSame('de_dust', $info['map']);
        self::assertSame('cstrike', $info['folder']);
        self::assertSame('Counter-Strike', $info['description']);
        self::assertSame(7, $info['players']);
        self::assertSame(32, $info['max_players']);
        self::assertSame(48, $info['protocol']);
        self::assertSame('d', $info['server_type']);
        self::assertSame('l', $info['platform']);
        self::assertSame(0, $info['password']);
        self::assertSame(1, $info['vac']);
        self::assertSame(3, $info['bots']);
    }

    public function test_parse_info_by_type_dispatches_on_response_byte(): void
    {
        $source = chr(17) . "S\x00m\x00f\x00d\x00";
        $gold = "a\x00S\x00m\x00f\x00d\x00";

        self::assertSame('S', $this->parser->parseInfoByType(A2SInfoParser::RESPONSE_INFO_SOURCE, $source)['hostname']);
        self::assertSame('S', $this->parser->parseInfoByType(A2SInfoParser::RESPONSE_INFO_GOLDSRC, $gold)['hostname']);
        self::assertNull($this->parser->parseInfoByType(0x00, $source));
    }

    public function test_parse_player_list_decodes_players(): void
    {
        $payload =
            chr(2) // player count
            . chr(0)
            . "Alice\x00"
            . pack('l', 10)
            . pack('f', 123.5)
            . chr(0)
            . "Bob\x00"
            . pack('l', -1)
            . pack('f', 0.0);

        $players = $this->parser->parsePlayerList($payload);

        self::assertCount(2, $players);
        self::assertSame('Alice', $players[0]['name']);
        self::assertSame(10, $players[0]['score']);
        self::assertSame(123.5, $players[0]['time']);
        self::assertSame('Bob', $players[1]['name']);
        self::assertSame(-1, $players[1]['score']);
        self::assertSame(0.0, $players[1]['time']);
    }

    public function test_parse_player_list_returns_empty_on_empty_payload(): void
    {
        self::assertSame([], $this->parser->parsePlayerList(''));
    }

    public function test_parse_player_list_stops_on_truncated_entry(): void
    {
        // Claims 3 players but only one complete record follows.
        $payload = chr(3) . chr(0) . "Solo\x00" . pack('l', 5) . pack('f', 1.0) . chr(0) . "Trunc\x00"; // missing score/time bytes

        $players = $this->parser->parsePlayerList($payload);

        self::assertCount(1, $players);
        self::assertSame('Solo', $players[0]['name']);
    }

    public function test_extra_data_steam_id_and_full_app_id_without_bcmath(): void
    {
        $payload =
            "\x11Host\x00map\x00rust\x00Rust\x00"
            . pack('v', 0xDA4A)
            . "\x05\x0A\x00dl\x00\x01"
            . "1.0\x00"
            . chr(0x10 | 0x01)
            . "\x10\x86\x01\x00\x01\x00\x10\x01"
            . pack('V', 252490)
            . "\x00\x00\x00\x80";

        $info = $this->parser->parseSourceInfo($payload);

        self::assertSame('76561197960365584', $info['steam_id']);
        self::assertSame('9223372036855028298', $info['game_id']);
        self::assertSame(252490, $info['app_id']);
    }

    public function test_mapper_drops_players_with_a_nan_session_time(): void
    {
        $result = A2SResultMapper::map(['hostname' => 'x'], [
            ['name' => 'nan', 'score' => 0, 'time' => NAN],
            ['name' => 'ok', 'score' => 0, 'time' => 60.0],
        ]);

        self::assertSame(['ok'], array_column($result->playersData, 'name'));
    }
}
