<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\Surfaces\SteamAccountCardLine;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Services\SteamService;
use Flute\Tests\Unit\Core\Integrations\ExternalApiTestCase;
use GuzzleHttp\Psr7\Response;
use ReflectionClass;

final class SteamAccountCardLineTest extends ExternalApiTestCase
{
    private const ROBIN = '76561197960435530';

    private const OPEN =
        '{"response":{"players":[{"steamid":"76561197960435530","communityvisibilitystate":3,"profilestate":1,'
            . '"personaname":"Robin","timecreated":1552608000}]}}';

    private const CLOSED =
        '{"response":{"players":[{"steamid":"76561197960435530","communityvisibilitystate":1,"profilestate":1,'
            . '"personaname":"Robin"}]}}';

    private const LEVEL = '{"response":{"player_level":12}}';

    private const GAMES = '{"response":{"game_count":1,"games":[{"appid":730,"playtime_forever":24725}]}}';

    private const NOTHING = '{"response":{}}';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    protected function setUp(): void
    {
        parent::setUp();

        SteamService::clearStaticCaches();
    }

    public function test_a_cold_cache_costs_three_requests_and_a_warm_one_none(): void
    {
        $line = $this->line([self::body(self::OPEN), self::body(self::LEVEL), self::body(self::GAMES)]);

        $cold = $line->line(self::ROBIN, 730);

        self::assertCount(3, $this->requests);
        self::assertSame(
            'gamelink.steam_account.created 03.2019 · gamelink.steam_account.level 12 · gamelink.steam_account.hours 412',
            $cold?->value,
        );
        self::assertSame(Audience::STAFF, $cold->visibility);

        self::assertEquals($cold, $line->line(self::ROBIN, 730));
        self::assertEquals($cold, $this->line([])->line(self::ROBIN, 730), 'Another request reads the same cache.');
        self::assertCount(3, $this->requests);
    }

    public function test_a_closed_profile_says_so_and_costs_one_request(): void
    {
        $line = $this->line([self::body(self::CLOSED)]);

        self::assertSame('gamelink.steam_account.hidden', $line->line(self::ROBIN, 730)?->value);
        self::assertCount(1, $this->requests);
    }

    public function test_parts_steam_did_not_give_are_left_out(): void
    {
        $line = $this->line([self::body(self::OPEN), self::body(self::NOTHING), self::body(self::NOTHING)]);

        self::assertSame('gamelink.steam_account.created 03.2019', $line->line(self::ROBIN, 730)?->value);
    }

    public function test_without_a_known_game_the_hours_are_not_asked_for(): void
    {
        $line = $this->line([self::body(self::OPEN), self::body(self::LEVEL)]);

        self::assertStringNotContainsString(
            'gamelink.steam_account.hours',
            (string) $line->line(self::ROBIN, null)?->value,
        );
        self::assertCount(2, $this->requests);
    }

    public function test_an_unavailable_steam_shows_no_line(): void
    {
        self::assertNull($this->line([new Response(503)])->line(self::ROBIN, 730));
        self::assertCount(1, $this->requests);
    }

    /** @param list<mixed> $responses */
    private function line(array $responses): SteamAccountCardLine
    {
        $api = $this->api($responses, register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
            $registry,
            static fn(): string => 'STEAMKEY0123456789ABCDEF',
        ));

        return new SteamAccountCardLine(
            new SteamService('STEAMKEY0123456789ABCDEF', $api),
            ( new ReflectionClass(PlayerPresence::class) )->newInstanceWithoutConstructor(),
        );
    }

    private static function body(string $json): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], $json);
    }
}
