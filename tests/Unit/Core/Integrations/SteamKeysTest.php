<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Services\SteamService;
use GuzzleHttp\Psr7\Response;

final class SteamKeysTest extends ExternalApiTestCase
{
    private const MAIN = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAA1111';

    private const RESERVE = 'BBBBBBBBBBBBBBBBBBBBBBBBBBBB2222';

    private const ROBIN = '76561197960435530';

    private const GABE = '76561197960287930';

    private const LEVEL = '{"response":{"player_level":42}}';

    private const BANS = '{"players":[{"SteamId":"76561197960435530","VACBanned":false,"NumberOfVACBans":0}]}';

    private const FORBIDDEN = '<html><body><h1>Forbidden</h1></body></html>';

    /** @var list<string> */
    private array $keys = [self::MAIN, self::RESERVE];

    protected function setUp(): void
    {
        parent::setUp();

        SteamService::clearStaticCaches();
    }

    public function test_a_refused_key_rests_and_the_reserve_takes_the_next_requests(): void
    {
        $steam = $this->steam([
            new Response(403, [], self::FORBIDDEN),
            self::body(self::BANS),
            self::body(self::LEVEL),
            self::body(self::LEVEL),
        ]);

        self::assertSame([], $steam->playerBans([self::ROBIN]));
        self::assertSame('key_rejected', $steam->freshness('bans', self::ROBIN)?->reason);
        self::assertSame([], $this->cacheKeys('extapi.steam.v1.'), 'A refused key is not a missing player.');

        self::assertArrayHasKey(self::ROBIN, $steam->playerBans([self::ROBIN]));
        self::assertSame([self::MAIN, self::RESERVE], $this->sentKeys());
        self::assertSame(
            ['resting', 'working'],
            array_column($this->steamKeys(fn(): array => $this->keys)->states(), 'state'),
        );
        self::assertSame('…2222', $this->steamKeys(fn(): array => $this->keys)->states()[1]['hint']);

        $steam->level(self::GABE);
        $this->now += 3601;
        $steam->level(self::ROBIN);

        self::assertSame([self::MAIN, self::RESERVE, self::RESERVE, self::MAIN], $this->sentKeys());
        self::assertStringNotContainsString(self::MAIN, implode(' ', $this->cacheKeys('')));
        self::assertStringNotContainsString(self::MAIN, serialize($this->cache->items));
    }

    public function test_a_limited_key_rests_less_than_a_refused_one(): void
    {
        $steam = $this->steam([new Response(429), self::body(self::LEVEL), self::body(self::LEVEL)]);

        self::assertNull($steam->level(self::ROBIN));
        self::assertSame('rate_limited', $steam->freshness('level', self::ROBIN)?->reason);
        self::assertSame('limited', $this->steamKeys(fn(): array => $this->keys)->states()[0]['reason']);
        $steam->level(self::GABE);
        $this->now += 901;
        $steam->refresh('level', self::GABE);
        $steam->level(self::GABE);

        self::assertSame([self::MAIN, self::RESERVE, self::MAIN], $this->sentKeys());
    }

    public function test_a_single_key_keeps_being_used_as_before(): void
    {
        $this->keys = [self::MAIN];
        $steam = $this->steam([new Response(403, [], self::FORBIDDEN), self::body(self::LEVEL)]);

        self::assertNull($steam->level(self::ROBIN));
        self::assertSame(42, $steam->level(self::GABE));
        self::assertSame([self::MAIN, self::MAIN], $this->sentKeys());
    }

    public function test_a_closed_friend_list_under_a_key_nobody_saw_working_is_settled_by_one_check(): void
    {
        $steam = $this->steam([
            new Response(401, [], '<html>Unauthorized</html>'),
            self::body(self::LEVEL),
            new Response(401, [], '<html>Unauthorized</html>'),
        ]);

        self::assertNull($steam->friends(self::GABE));
        self::assertSame(ExternalResult::MISSING, $steam->freshness('friends', self::GABE)?->status);
        self::assertNull($steam->friends(self::GABE));
        self::assertCount(3, $this->requests, 'Hidden is remembered once the key proved itself.');
    }

    public function test_a_bad_key_never_makes_a_friend_list_look_closed(): void
    {
        $this->keys = [self::MAIN];
        $steam = $this->steam([
            new Response(401, [], '<html>Unauthorized</html>'),
            new Response(403, [], self::FORBIDDEN),
            new Response(401, [], '<html>Unauthorized</html>'),
        ]);

        self::assertNull($steam->friends(self::GABE));
        self::assertSame(ExternalResult::UNAVAILABLE, $steam->freshness('friends', self::GABE)?->status);
        self::assertSame([], $this->cacheKeys('extapi.steam.v1.'), 'Nothing is remembered about the profile.');
        self::assertSame('rejected', $this->steamKeys(fn(): array => $this->keys)->states()[0]['reason']);

        self::assertNull($steam->friends(self::GABE));
        self::assertSame('key_rejected', $steam->freshness('friends', self::GABE)?->reason);
        self::assertCount(3, $this->requests, 'A key known to be refused is not checked again.');
    }

    public function test_every_key_can_be_checked_on_its_own(): void
    {
        $steam = $this->steam([new Response(403, [], self::FORBIDDEN), self::body(self::LEVEL)]);

        self::assertSame('key_rejected', $steam->checkKey(self::MAIN));
        self::assertNull($steam->checkKey(self::RESERVE));
        self::assertSame([self::MAIN, self::RESERVE], $this->sentKeys());
        self::assertSame(
            ['resting', 'working'],
            array_column($this->steamKeys(fn(): array => $this->keys)->states(), 'state'),
        );
    }

    /** @param list<mixed> $responses */
    private function steam(array $responses): SteamService
    {
        $api = $this->api($responses, register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
            $registry,
            fn(): array => $this->keys,
        ));

        return new SteamService(self::MAIN, $api);
    }

    /** @return list<string> */
    private function sentKeys(): array
    {
        return array_map(static function ($request): string {
            parse_str($request->getUri()->getQuery(), $query);

            return (string) ( $query['key'] ?? '' );
        }, $this->requests);
    }

    private static function body(string $json): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], $json);
    }
}
