<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\Drivers\AseQueryDriver;
use Flute\Core\ServerQuery\Drivers\FiveMQueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy1QueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy2QueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy3QueryDriver;
use Flute\Core\ServerQuery\Drivers\MinecraftBedrockQueryDriver;
use Flute\Core\ServerQuery\Drivers\MinecraftJavaQueryDriver;
use Flute\Core\ServerQuery\Drivers\PalworldQueryDriver;
use Flute\Core\ServerQuery\Drivers\Quake3QueryDriver;
use Flute\Core\ServerQuery\Drivers\SampQueryDriver;
use Flute\Core\ServerQuery\Drivers\SatisfactoryQueryDriver;
use Flute\Core\ServerQuery\Drivers\TeeworldsQueryDriver;
use Flute\Core\ServerQuery\Drivers\TerrariaQueryDriver;
use Flute\Core\ServerQuery\Drivers\Unreal2QueryDriver;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Tests\Support\FluteTestCase;

/**
 * HTTP-protocol answers are written from the documentation (no public server exposes them); the rest are live.
 */
final class ProtocolParsersTest extends FluteTestCase
{
    private const FIXTURES = BASE_PATH . '/tests/Fixtures/ServerQuery/';

    public function test_minecraft_java_status_with_chat_component_and_sample(): void
    {
        $result = MinecraftJavaQueryDriver::parseStatus($this->json('minecraft/java_status_chat.json'));

        self::assertSame('Example Network - now open', $result->hostname);
        self::assertSame(12, $result->players);
        self::assertSame(100, $result->maxPlayers);
        self::assertSame('Paper 1.21.4', $result->version);
        self::assertSame(['player01', 'player02'], array_column($result->playersData, 'name'));
        self::assertArrayNotHasKey('favicon', $result->additional);
    }

    public function test_minecraft_java_live_status(): void
    {
        $result = MinecraftJavaQueryDriver::parseStatus($this->json('minecraft/java_status.json'));

        self::assertTrue($result->online);
        self::assertSame(24337, $result->players);
        self::assertSame(200000, $result->maxPlayers);
        self::assertStringStartsWith('Hypixel Network', (string) $result->hostname);
    }

    public function test_minecraft_legacy_kick_packets(): void
    {
        $modern = "\xFF" . self::utf16("§1\x0047\x001.4.2\x00A §aLegacy§r server\x003\x0020");
        $result = MinecraftJavaQueryDriver::parseLegacy($modern);
        self::assertSame('A Legacy server', $result->hostname);
        self::assertSame([3, 20, '1.4.2'], [$result->players, $result->maxPlayers, $result->version]);

        $beta = MinecraftJavaQueryDriver::parseLegacy("\xFF" . self::utf16('Old world§5§10'));
        self::assertSame(['Old world', 5, 10], [$beta->hostname, $beta->players, $beta->maxPlayers]);
    }

    public function test_minecraft_bedrock_pong(): void
    {
        $result = MinecraftBedrockQueryDriver::parsePong($this->bytes('minecraft/bedrock_pong.bin'));

        self::assertSame('HALLOWEEN EVENT, HUNT + MAPS', $result->hostname);
        self::assertSame(9306, $result->players);
        self::assertSame(55000, $result->maxPlayers);
        self::assertSame('1.26.50', $result->version);
    }

    public function test_gamespy3_fragments_arrive_out_of_order(): void
    {
        $fragments = GameSpy3QueryDriver::fragments([
            $this->bytes('gamespy3/bf2_2.bin'),
            $this->bytes('gamespy3/bf2_0.bin'),
        ]);
        self::assertNull($fragments, 'a missing middle fragment keeps the set open');

        $result = GameSpy3QueryDriver::parse(GameSpy3QueryDriver::fragments([
            $this->bytes('gamespy3/bf2_2.bin'),
            $this->bytes('gamespy3/bf2_0.bin'),
            $this->bytes('gamespy3/bf2_1.bin'),
        ]) ?? []);

        self::assertSame('2F4Y.com - Best Maps No Rules!', $result->hostname);
        self::assertSame('Mashtuur City', $result->map);
        self::assertSame([61, 64], [$result->players, $result->maxPlayers]);
        self::assertCount(59, $result->playersData);
        self::assertFalse($result->password);
    }

    public function test_gamespy3_bots_stay_out_of_the_player_list(): void
    {
        $result = GameSpy3QueryDriver::parse([
            "hostname\0PR\0numplayers\x001\0maxplayers\x0064\0\0"
                . "\x01player_\0\0Human\0Bot\0\0score_\0\x005\x003\0\0AIBot_\0\x000\x001\0\0",
        ]);

        self::assertSame(1, $result->players);
        self::assertSame(1, $result->bots);
        self::assertSame(['Human'], array_column($result->playersData, 'name'));
    }

    public function test_gamespy1_parts_merge_by_query_id(): void
    {
        $parts = array_map($this->bytes(...), ['gamespy1/ut99_3.bin', 'gamespy1/ut99_1.bin', 'gamespy1/ut99_0.bin']);
        self::assertNull(GameSpy1QueryDriver::merge($parts), 'part 2 is missing');

        $parts[] = $this->bytes('gamespy1/ut99_2.bin');
        $result = GameSpy1QueryDriver::parse(GameSpy1QueryDriver::merge($parts) ?? []);

        self::assertSame('CTF-DukuCB3(nw)', $result->map);
        self::assertSame([18, 18], [$result->players, $result->maxPlayers]);
        self::assertCount(18, $result->playersData);
    }

    public function test_gamespy1_numeric_keys_do_not_break_parsing(): void
    {
        $result = GameSpy1QueryDriver::parse(
            GameSpy1QueryDriver::merge(['\\hostname\\Srv\\7\\x\\player_0\\Ann\\final\\']) ?? [],
        );

        self::assertSame('Srv', $result->hostname);
        self::assertSame(1, $result->players);
    }

    public function test_gamespy2_info_and_players(): void
    {
        $result = GameSpy2QueryDriver::parse(
            substr($this->bytes('gamespy2/halo_info.bin'), 5),
            substr($this->bytes('gamespy2/halo_players.bin'), 5),
        );

        self::assertSame('bloodgulch', $result->map);
        self::assertSame([4, 16], [$result->players, $result->maxPlayers]);
        self::assertCount(4, $result->playersData);
    }

    public function test_ase_multi_theft_auto(): void
    {
        $result = AseQueryDriver::parse($this->bytes('ase/mta.bin'));

        self::assertSame('Free Valley | Gang War, multi-language', $result->hostname);
        self::assertSame('Gang War', $result->mode);
        self::assertSame('1.7', $result->version);
        self::assertSame(100, $result->maxPlayers);
    }

    public function test_quake3_status_with_players(): void
    {
        $result = Quake3QueryDriver::parse($this->bytes('quake3/cod4_status.bin'));

        self::assertSame('PAK PRONESS', $result->hostname);
        self::assertSame('mp_citystreets', $result->map);
        self::assertSame([20, 64], [$result->players, $result->maxPlayers]);
    }

    public function test_unreal2_strips_colors_and_reads_ports(): void
    {
        $result = Unreal2QueryDriver::parse($this->bytes('unreal2/ut2004_info.bin'), [$this->bytes(
            'unreal2/ut2004_players_0.bin',
        )]);

        self::assertSame('Welcome To SoL1! (New!) Noob Friendly Server Chicago', $result->hostname);
        self::assertSame(32, $result->maxPlayers);
        self::assertSame(7777, $result->additional['game_port']);
    }

    public function test_teeworlds_takes_real_counts_from_the_name_suffix(): void
    {
        $result = TeeworldsQueryDriver::parse($this->bytes('teeworlds/ddnet_inf3.bin'));

        self::assertSame('GameUp | Block | +МЕГА x2.5 +DUELS', $result->hostname);
        self::assertSame([9, 127], [$result->players, $result->maxPlayers]);
        self::assertCount(9, $result->playersData);
    }

    public function test_samp_info_and_client_list(): void
    {
        $info = SampQueryDriver::parseInfo($this->bytes('samp/info.bin'));
        $players = SampQueryDriver::parsePlayers($this->bytes('samp/players.bin'));

        self::assertSame(
            '•••••••••• THE WAR SERVER ••••••••••',
            $info->hostname,
            'Windows-1252 bullets decode to UTF-8',
        );
        self::assertSame(54, $info->players);
        self::assertCount(54, $players);
    }

    public function test_fivem_http_and_udp_answers(): void
    {
        $result = FiveMQueryDriver::parse(
            $this->json('fivem/dynamic.json'),
            $this->json('fivem/info.json'),
            $this->json('fivem/players.json'),
        );

        self::assertSame('Example RP', $result->hostname);
        self::assertSame([42, 128], [$result->players, $result->maxPlayers]);
        self::assertSame(['roleplay', 'serious', 'economy'], $result->tags);
        self::assertSame(['player01', 'player02'], array_column($result->playersData, 'name'));
        self::assertArrayNotHasKey('banner_connecting', $result->additional['vars']);

        $udp = FiveMQueryDriver::parseInfoResponse($this->bytes('fivem/info_response.bin'));
        self::assertSame(['Example Freeroam', 5, 48, 'Freeroam'], [
            $udp->hostname,
            $udp->players,
            $udp->maxPlayers,
            $udp->mode,
        ]);
    }

    public function test_terraria_status_and_missing_token(): void
    {
        $result = TerrariaQueryDriver::parse($this->json('terraria/status.json'));
        self::assertSame(['Example Terraria', 'Example World', 2, 16], [
            $result->hostname,
            $result->map,
            $result->players,
            $result->maxPlayers,
        ]);

        try {
            TerrariaQueryDriver::parse($this->json('terraria/unauthorized.json'));
            self::fail('a 401 status must ask for the token');
        } catch (QueryFailure $e) {
            self::assertSame(QueryResult::ERROR_NEEDS_SETTING, $e->reason);
        }
    }

    public function test_palworld_keeps_only_player_names(): void
    {
        $result = PalworldQueryDriver::parse(
            $this->json('palworld/info.json'),
            $this->json('palworld/metrics.json'),
            $this->json('palworld/players.json'),
        );

        self::assertSame([2, 32], [$result->players, $result->maxPlayers]);
        self::assertSame(['player01', 'player02'], array_column($result->playersData, 'name'));
        self::assertStringNotContainsString('203.0.113', (string) json_encode($result));
    }

    public function test_satisfactory_state_reply_and_game_state(): void
    {
        $result = SatisfactoryQueryDriver::parseState($this->bytes('satisfactory/state_reply.bin'));
        SatisfactoryQueryDriver::addGameState($result, $this->json('satisfactory/server_state.json'));

        self::assertSame('Example Factory', $result->hostname);
        self::assertSame('385634', $result->version);
        self::assertSame('playing', $result->additional['state']);
        self::assertSame([3, 4], [$result->players, $result->maxPlayers]);
    }

    public function test_wrong_protocol_answers_are_reported_as_such(): void
    {
        foreach ([
            static fn() => AseQueryDriver::parse('HTTP/1.1 400'),
            static fn() => Quake3QueryDriver::parse("\xFF\xFF\xFF\xFFprint\nbad"),
            static fn() => TeeworldsQueryDriver::parse(str_repeat("\xFF", 20)),
            static fn() => MinecraftBedrockQueryDriver::parsePong("\x1C"),
            static fn() => MinecraftJavaQueryDriver::parseLegacy('nope'),
            static fn() => SatisfactoryQueryDriver::parseState('x'),
        ] as $parse) {
            try {
                $parse();
                self::fail('expected a wrong-protocol failure');
            } catch (QueryFailure $e) {
                self::assertSame(QueryResult::ERROR_WRONG_PROTOCOL, $e->reason);
            }
        }
    }

    private function bytes(string $file): string
    {
        return (string) file_get_contents(self::FIXTURES . $file);
    }

    /** @return array<array-key, mixed> */
    private function json(string $file): array
    {
        return (array) json_decode($this->bytes($file), true);
    }

    private static function utf16(string $text): string
    {
        $encoded = (string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');

        return pack('n', intdiv(strlen($encoded), 2)) . $encoded;
    }
}
