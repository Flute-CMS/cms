<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api\GameLink;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkChatCommand;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerService;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

/** Offline ids never pass as online ones, and each server accepts only its own kind. */
final class LinkIdentityAuthModeTest extends FluteTestCase
{
    private const ONLINE = '069a79f4-44e9-4726-a5be-fca90e38aaf5';
    // UUID v3 of "OfflinePlayer:Notch"
    private const OFFLINE = 'b50ad385-829d-3141-a216-7e7d7539ba7f';

    public function test_uuid_version_decides_the_minecraft_type(): void
    {
        $ids = $this->identities();

        self::assertSame(self::ONLINE, $ids->tryParse('minecraft:' . self::ONLINE)?->value);
        self::assertNull($ids->tryParse('minecraft:' . self::OFFLINE));
        self::assertSame(
            self::OFFLINE,
            $ids->tryParse('minecraft_offline:' . str_replace('-', '', self::OFFLINE))?->value,
        );
        self::assertNull($ids->tryParse('minecraft_offline:' . self::ONLINE));
        self::assertFalse($ids->isVerified('minecraft_offline'));
        self::assertTrue($ids->isVerified('minecraft'));
    }

    public function test_a_module_type_names_the_games_whose_players_it_identifies(): void
    {
        $ids = $this->identities();
        $ids->register('example', verified: true, games: ['Example', 'example2']);
        $queue = ( new \ReflectionClass(\Flute\Core\Servers\CommandDeliveryQueue::class) )->newInstanceWithoutConstructor();

        self::assertSame('example', $ids->typeForGame(' EXAMPLE '));
        self::assertNull($ids->typeForGame('730'));
        self::assertSame(
            'example',
            ( new \Flute\Core\Servers\Adapters\LinkGameAdapter(
                null,
                'example2',
                $queue,
                $ids->typeForGame('example2'),
            ) )->identityType(),
        );
        self::assertSame(
            'steam',
            ( new \Flute\Core\Servers\Adapters\LinkGameAdapter(null, '730', $queue) )->identityType(),
        );
    }

    public function test_server_mode_filters_types_and_account_trust(): void
    {
        $ids = $this->identities();
        $online = $this->server(null);
        $offline = $this->server(LinkIdentity::MODE_OFFLINE);
        $protected = $this->server(LinkIdentity::MODE_OFFLINE_PROTECTED);

        self::assertNotNull($ids->tryParseFor($online, 'minecraft:' . self::ONLINE));
        self::assertNull($ids->tryParseFor($online, 'minecraft_offline:' . self::OFFLINE));
        self::assertNull($ids->tryParseFor($offline, 'minecraft:' . self::ONLINE));
        self::assertNull($ids->tryParseFor($offline, 'steam:76561198000000001'));

        $cracked = $ids->parseFor($offline, 'minecraft_offline:' . self::OFFLINE);
        self::assertFalse($ids->trustsAccount($offline, $cracked));
        self::assertTrue($ids->trustsAccount($protected, $cracked));

        $this->expectException(ApiException::class);
        $ids->parseFor($offline, 'minecraft:' . self::ONLINE);
    }

    public function test_non_steam_authid_is_its_own_unverified_type(): void
    {
        $ids = $this->identities();

        self::assertSame('STEAM_0:1:12345', $ids->tryParse('steam_offline:steam_0:1:12345')?->value);
        self::assertSame(
            'VALVE_0:0:777',
            $ids->tryParse(['type' => 'steam_offline', 'value' => ' VALVE_0:0:777 '])?->value,
        );
        self::assertNull($ids->tryParse('steam_offline:STEAM_ID_LAN'));
        self::assertNull($ids->tryParse('steam_offline:76561198000000001'));
        self::assertFalse($ids->isVerified('steam_offline'));
    }

    public function test_mixed_server_takes_both_kinds_and_trusts_only_verified(): void
    {
        $ids = $this->identities();
        $mixed = $this->server(LinkIdentity::MODE_MIXED);

        $steam = $ids->parseFor($mixed, 'steam:76561198000000001');
        $pirate = $ids->parseFor($mixed, 'steam_offline:STEAM_0:1:12345');

        self::assertTrue($ids->trustsAccount($mixed, $steam));
        self::assertFalse($ids->trustsAccount($mixed, $pirate));
        self::assertNull($ids->tryParseFor($this->server(null), 'steam_offline:STEAM_0:1:12345'));
    }

    public function test_offered_modes_follow_the_game_and_keep_the_stored_one(): void
    {
        $ids = $this->identities();
        $ids->register('nick', verified: false, games: ['nickgame']);

        self::assertSame(LinkIdentity::MODES, $ids->modesFor($this->server(null, '10')));
        self::assertSame(
            [LinkIdentity::MODE_ONLINE, LinkIdentity::MODE_OFFLINE, LinkIdentity::MODE_OFFLINE_PROTECTED],
            $ids->modesFor($this->server(null, 'minecraft')),
        );
        self::assertSame([LinkIdentity::MODE_ONLINE], $ids->modesFor($this->server(null, '730')));
        self::assertSame(
            [LinkIdentity::MODE_ONLINE, LinkIdentity::MODE_OFFLINE],
            $ids->modesFor($this->server(LinkIdentity::MODE_OFFLINE, '730')),
        );
        self::assertSame(
            [LinkIdentity::MODE_ONLINE, LinkIdentity::MODE_OFFLINE, LinkIdentity::MODE_OFFLINE_PROTECTED],
            $ids->modesFor($this->server(null, 'nickgame')),
        );
    }

    public function test_link_command_matches_the_game_chat(): void
    {
        self::assertSame('!link', LinkChatCommand::of('730'));
        self::assertSame('!link', LinkChatCommand::of('4000'));
        self::assertSame('/link', LinkChatCommand::of('minecraft'));
        self::assertSame('/link', LinkChatCommand::of('10'));
        self::assertSame('/link', LinkChatCommand::of('samp'));
    }

    private function identities(): LinkIdentity
    {
        return new LinkIdentity(new PlayerService(new SurfaceRegistry()));
    }

    private function server(?string $mode, string $game = '730'): Server
    {
        $server = new Server();
        $server->mod = $game;
        $server->setSettings($mode === null ? [] : [LinkIdentity::SETTING_AUTH_MODE => $mode]);

        return $server;
    }
}
