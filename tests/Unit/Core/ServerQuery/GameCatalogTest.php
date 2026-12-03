<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\ServerQuery\Transport\UdpSocket;
use Flute\Tests\Support\FluteTestCase;

final class GameCatalogTest extends FluteTestCase
{
    public function test_query_port_follows_offset_fixed_port_and_explicit_setting(): void
    {
        self::assertSame(2457, GameCatalog::queryPort('valheim', 2456));
        self::assertSame(22126, GameCatalog::queryPort('mta', 22003));
        self::assertSame(27016, GameCatalog::queryPort('221100', 2302));
        self::assertSame(27015, GameCatalog::queryPort('730', 27015));
        self::assertSame(30000, GameCatalog::queryPort('valheim', 2456, ['query_port' => '30000']));
        self::assertSame(2457, GameCatalog::queryPort('valheim', 2456, ['query_port' => '']));
    }

    public function test_unknown_games_are_queried_as_a2s(): void
    {
        self::assertSame(GameCatalog::VALVE, GameCatalog::protocol('some_future_game'));
        self::assertSame(27015, GameCatalog::defaultPort('some_future_game'));
    }

    public function test_every_catalogued_protocol_has_a_driver(): void
    {
        $service = new ServerQueryService();

        foreach (array_map(strval(...), GameCatalog::keys()) as $game) {
            self::assertSame(
                GameCatalog::protocol($game) !== GameCatalog::EOS,
                $service->hasDriver($game),
                "{$game}: a driver exactly when the game has a query protocol",
            );
        }
    }

    public function test_game_without_public_protocol_answers_unsupported(): void
    {
        $result = ( new ServerQueryService() )->queryRaw('203.0.113.1', 7777, 'ark_asa');

        self::assertFalse($result->online);
        self::assertSame(QueryResult::ERROR_UNSUPPORTED, $result->error);
    }

    public function test_token_games_are_listed_for_the_form(): void
    {
        self::assertSame('required', GameCatalog::token('palworld'));
        self::assertSame('optional', GameCatalog::token('satisfactory'));
        self::assertContains('terraria', GameCatalog::keysWithToken());
        self::assertNull(GameCatalog::token('730'));
    }

    public function test_closed_udp_port_is_told_apart_from_silence(): void
    {
        // Bind and release a port so nothing listens on it.
        $probe = stream_socket_server('udp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);
        self::assertNotFalse($probe);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        try {
            UdpSocket::open('127.0.0.1', $port, 2)->request('ping');
            self::fail('a closed port cannot answer');
        } catch (QueryFailure $e) {
            self::assertSame(QueryResult::ERROR_CLOSED, $e->reason);
        }
    }
}
