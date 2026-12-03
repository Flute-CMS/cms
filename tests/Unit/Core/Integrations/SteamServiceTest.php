<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Integrations\Steam\SteamBans;
use Flute\Core\Integrations\Steam\SteamGame;
use Flute\Core\Services\SteamService;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;

final class SteamServiceTest extends ExternalApiTestCase
{
    private const KEY = 'STEAMKEY0123456789ABCDEF';

    private const ROBIN = '76561197960435530';

    private const GABE = '76561197960287930';

    private const SUMMARIES =
        '{"response":{"players":[{"steamid":"76561197960435530","communityvisibilitystate":3,'
            . '"profilestate":1,"personaname":"Robin","profileurl":"https://steamcommunity.com/id/robinwalker/",'
            . '"avatar":"https://avatars.steamstatic.com/f1dd.jpg","avatarmedium":"https://avatars.steamstatic.com/f1dd_medium.jpg",'
            . '"avatarfull":"https://avatars.steamstatic.com/f1dd_full.jpg","avatarhash":"f1dd","lastlogoff":1700000000,'
            . '"personastate":0,"realname":"Robin Walker","primaryclanid":"103582791429521412","timecreated":1063407589,'
            . '"personastateflags":0,"loccountrycode":"US"}]}}';

    private const BANS =
        '{"players":[{"SteamId":"76561197960435530","CommunityBanned":false,"VACBanned":true,'
            . '"NumberOfVACBans":2,"DaysSinceLastBan":1432,"NumberOfGameBans":1,"EconomyBan":"none"}]}';

    private const OWNED =
        '{"response":{"game_count":2,"games":[{"appid":730,"name":"Counter-Strike 2",'
            . '"playtime_2weeks":310,"playtime_forever":125040,"img_icon_url":"8dbc","playtime_windows_forever":125040,'
            . '"rtime_last_played":1700000000},{"appid":440,"name":"Team Fortress 2","playtime_forever":55,'
            . '"img_icon_url":"e3f5","has_community_visible_stats":true}]}}';

    private const RECENT =
        '{"response":{"total_count":1,"games":[{"appid":730,"name":"Counter-Strike 2",'
            . '"playtime_2weeks":310,"playtime_forever":125040,"img_icon_url":"8dbc"}]}}';

    private const FRIENDS =
        '{"friendslist":{"friends":[{"steamid":"76561197960287930","relationship":"friend",'
            . '"friend_since":1300000000},{"steamid":"76561197960265731","relationship":"friend","friend_since":0}]}}';

    private const GROUPS = '{"response":{"success":true,"groups":[{"gid":"4"},{"gid":"26257348"}]}}';

    private const INVENTORY =
        '{"assets":[{"appid":730,"contextid":"2","assetid":"31","classid":"310","instanceid":"0",'
            . '"amount":"1"}],"descriptions":[{"appid":730,"classid":"310","instanceid":"0","market_hash_name":"AK-47 | Redline",'
            . '"tradable":1,"marketable":1}],"total_inventory_count":1,"success":1,"rwgrsn":-2}';

    private const SUMMARY_PRIVATE =
        '{"response":{"players":[{"steamid":"76561197960287930","communityvisibilitystate":1,"profilestate":1,'
            . '"personaname":"Rabscuttle","profileurl":"https://steamcommunity.com/id/gabelogannewell/",'
            . '"avatar":"https://avatars.steamstatic.com/c5d5.jpg","avatarmedium":"https://avatars.steamstatic.com/c5d5_medium.jpg",'
            . '"avatarfull":"https://avatars.steamstatic.com/c5d5_full.jpg","avatarhash":"c5d5","personastate":0}]}}';

    private const HIDDEN = '{"response":{}}';

    private string $key = self::KEY;

    protected function setUp(): void
    {
        parent::setUp();

        SteamService::clearStaticCaches();
    }

    public function test_bans_are_read_per_player_and_cached_per_player(): void
    {
        $steam = $this->steam([self::body(self::BANS)]);

        $bans = $steam->playerBans(['STEAM_0:0:84901', self::GABE, 'not-a-steam-id']);

        self::assertSame([self::ROBIN], array_map('strval', array_keys($bans)));
        self::assertEquals(new SteamBans(true, 2, 1, 1432, false, 'none'), $bans[self::ROBIN]);
        self::assertSame('/ISteamUser/GetPlayerBans/v1/', $this->requests[0]->getUri()->getPath());
        parse_str($this->requests[0]->getUri()->getQuery(), $query);
        self::assertSame(self::ROBIN . ',' . self::GABE, $query['steamids']);
        self::assertSame(self::KEY, $query['key']);
        self::assertSame(ExternalResult::FRESH, $steam->freshness('bans', self::ROBIN)?->status);
        self::assertSame(ExternalResult::MISSING, $steam->freshness('bans', self::GABE)?->status);

        $steam->playerBans([self::ROBIN, self::GABE]);

        self::assertCount(1, $this->requests, 'Known and known-missing players cost nothing.');
        self::assertStringNotContainsString(self::KEY, serialize($this->cache->items));
        self::assertStringNotContainsString(self::KEY, implode(' ', $this->cacheKeys('')));
    }

    public function test_owned_games_playtime_and_an_empty_answer_that_is_not_remembered(): void
    {
        $steam = $this->steam([self::body(self::OWNED), self::body(self::HIDDEN), self::body(self::HIDDEN)]);

        $games = $steam->ownedGames(self::ROBIN);

        self::assertEquals(
            [new SteamGame(730, 'Counter-Strike 2', 125040, 310), new SteamGame(440, 'Team Fortress 2', 55, 0)],
            $games,
        );
        self::assertEquals([new SteamGame(440, 'Team Fortress 2', 55, 0)], $steam->ownedGames(self::ROBIN, 440));
        self::assertSame(125040, $steam->playtimeMinutes(self::ROBIN, 730));
        self::assertSame(0, $steam->playtimeMinutes(self::ROBIN, 570), 'A public library without the game is zero.');
        self::assertCount(1, $this->requests);

        self::assertNull($steam->ownedGames(self::GABE));
        self::assertSame('empty_response', $steam->freshness('games', self::GABE)?->reason);
        self::assertNull($steam->playtimeMinutes(self::GABE, 730), 'Unknown is not zero.');
        self::assertCount(3, $this->requests, 'An answer without game_count is not remembered as a hidden library.');
        self::assertNull($steam->ownedGames('garbage'));
    }

    public function test_an_empty_answer_during_an_outage_keeps_the_known_library(): void
    {
        $steam = $this->steam([
            self::body(self::OWNED),
            self::body(self::HIDDEN),
            self::body('{"response":{"game_count":0}}'),
        ]);
        $steam->ownedGames(self::ROBIN);
        $steam->refresh('games', self::ROBIN);

        self::assertCount(2, $steam->ownedGames(self::ROBIN) ?? []);
        self::assertTrue($steam->freshness('games', self::ROBIN)?->isStale());

        self::assertSame([], $steam->ownedGames(self::GABE), 'A library with no games is an empty list.');
    }

    public function test_accounts_past_the_old_id_range_are_still_asked_about(): void
    {
        $recent = '76561200000000001';
        $steam = $this->steam([
            self::body(str_replace(self::ROBIN, $recent, self::SUMMARIES)),
            self::body(str_replace(self::ROBIN, $recent, self::BANS)),
        ]);

        self::assertSame('Robin', $steam->getUsersInfo([$recent])[$recent]['name'] ?? null);
        self::assertArrayHasKey($recent, $steam->playerBans([$recent]));
    }

    public function test_recent_games_and_level(): void
    {
        $steam = $this->steam([
            self::body(self::RECENT),
            self::body('{"response":{"total_count":0}}'),
            self::body('{"response":{"player_level":42}}'),
            self::body(self::HIDDEN),
        ]);

        self::assertEquals([new SteamGame(730, 'Counter-Strike 2', 125040, 310)], $steam->recentGames(self::ROBIN));
        self::assertSame([], $steam->recentGames(self::GABE), 'Nothing played lately is an empty list, not hidden.');
        self::assertSame(42, $steam->level(self::ROBIN));
        self::assertNull($steam->level(self::GABE));
    }

    public function test_friends_of_an_open_and_of_a_closed_profile(): void
    {
        $steam = $this->steam([self::body(self::FRIENDS), new Response(401, [], '<html>Unauthorized</html>')]);

        self::assertSame([self::GABE, '76561197960265731'], $steam->friends(self::ROBIN));
        parse_str($this->requests[0]->getUri()->getQuery(), $query);
        self::assertSame('friend', $query['relationship']);

        self::assertNull($steam->friends(self::GABE));
        self::assertNull($steam->friends(self::GABE));
        self::assertCount(2, $this->requests, 'A closed friend list is remembered, not retried.');
        self::assertSame(ExternalResult::MISSING, $steam->freshness('friends', self::GABE)?->status);
    }

    public function test_groups_are_64_bit_ids_and_a_closed_profile_is_null(): void
    {
        $steam = $this->steam([
            self::body(self::GROUPS),
            new Response(403, [], '{"response":{"success":false,"error":"Private profile"}}'),
            self::body('{"response":{"success":false}}'),
        ]);

        self::assertSame(['103582791429521412', '103582791455778756'], $steam->groups(self::ROBIN));
        self::assertNull($steam->groups(self::GABE));
        self::assertNull($steam->groups('76561197960265731'));
        self::assertNull($steam->groups(self::GABE));
        self::assertCount(3, $this->requests);
    }

    public function test_inventory_is_the_raw_answer_of_the_community_host(): void
    {
        $steam = $this->steam([self::body(self::INVENTORY), new Response(403, [], 'null')]);

        $open = $steam->inventory(self::ROBIN, 730);
        $closed = $steam->inventory(self::GABE, 730);

        self::assertSame(ExternalResult::FRESH, $open->status);
        self::assertSame('31', $open->data['assets'][0]['assetid']);
        self::assertSame('steamcommunity.com', $this->requests[0]->getUri()->getHost());
        self::assertSame('/inventory/' . self::ROBIN . '/730/2', $this->requests[0]->getUri()->getPath());
        self::assertStringNotContainsString('key=', $this->requests[0]->getUri()->getQuery());
        self::assertSame(ExternalResult::MISSING, $closed->status);
        self::assertSame(ExternalResult::MISSING, $steam->inventory('garbage', 730)->status);

        $steam->refresh('inventory', self::ROBIN);

        self::assertSame(ExternalResult::UNAVAILABLE, $steam->inventory(self::ROBIN, 730)->status);
    }

    public function test_inventory_asks_for_a_page_steam_accepts_and_tells_empty_from_limited(): void
    {
        $steam = $this->steam([
            self::body('{"total_inventory_count":0,"success":1,"rwgrsn":-2}'),
            new Response(429, [], 'null'),
        ]);

        $empty = $steam->inventory(self::ROBIN, 730);
        $limited = $steam->inventory(self::GABE, 730);

        parse_str($this->requests[0]->getUri()->getQuery(), $query);
        self::assertLessThanOrEqual(2000, (int) $query['count'], 'A larger page is refused by Steam.');
        self::assertSame(ExternalResult::FRESH, $empty->status, 'An empty inventory is not a hidden one.');
        self::assertSame(0, $empty->data['total_inventory_count']);
        self::assertSame(ExternalResult::UNAVAILABLE, $limited->status);
        self::assertSame('rate_limited', $limited->reason);
    }

    public function test_a_summary_is_the_raw_row_and_a_closed_profile_lacks_the_private_fields(): void
    {
        $steam = $this->steam([self::body(self::SUMMARIES), self::body(self::SUMMARY_PRIVATE), new Response(503)]);

        $open = $steam->summary('STEAM_0:0:84901');
        $closed = $steam->summary(self::GABE);

        self::assertSame(3, $open['communityvisibilitystate']);
        self::assertSame(1063407589, $open['timecreated']);
        self::assertSame(1, $closed['communityvisibilitystate']);
        self::assertArrayNotHasKey('timecreated', $closed);
        self::assertNull($steam->summary('76561197960265731'), 'An outage is not a profile.');
        self::assertNull($steam->summary('garbage'));
        self::assertSame($open, $steam->summary(self::ROBIN));
        self::assertCount(3, $this->requests);
    }

    public function test_the_key_check_always_asks_steam_and_names_what_is_wrong(): void
    {
        $steam = $this->steam([
            self::body('{"response":{"player_level":42}}'),
            self::body('{"response":{"player_level":42}}'),
            new Response(403, [], '<html><body><h1>Forbidden</h1></body></html>'),
            new Response(401, [], '<html><body><h1>Unauthorized</h1></body></html>'),
            new Response(503),
        ]);

        self::assertNull($steam->checkKey());
        self::assertNull($steam->checkKey());
        self::assertCount(2, $this->requests, 'A check is never answered from the cache.');
        self::assertSame('key_rejected', $steam->checkKey());
        self::assertSame('key_rejected', $steam->checkKey());
        self::assertSame('http_5xx', $steam->checkKey());

        $this->limiter = static function (array $criteria): void {
            throw new TooManyRequestsException();
        };
        self::assertSame('rate_limited', $steam->checkKey());

        $this->key = '';
        self::assertSame('not_configured', $this->steam([])->checkKey());
    }

    public function test_refresh_sends_the_next_read_to_the_network_and_keeps_the_old_answer_for_a_failure(): void
    {
        $steam = $this->steam([self::body(self::BANS), new Response(500), self::body(self::BANS)]);
        $steam->playerBans([self::ROBIN]);

        $steam->refresh('bans', self::ROBIN);

        self::assertCount(1, $this->requests, 'refresh() itself asks nothing.');
        self::assertSame(ExternalResult::STALE, $steam->freshness('bans', self::ROBIN)?->status);

        $bans = $steam->playerBans([self::ROBIN]);

        self::assertCount(2, $this->requests);
        self::assertSame(2, $bans[self::ROBIN]->vacBans);
        self::assertTrue($steam->freshness('bans', self::ROBIN)?->isStale());

        $steam->playerBans([self::ROBIN]);

        self::assertSame(ExternalResult::FRESH, $steam->freshness('bans', self::ROBIN)?->status);

        $this->expectException(InvalidArgumentException::class);
        $steam->refresh('wishlist', self::ROBIN);
    }

    public function test_without_a_key_every_block_is_unavailable_and_nothing_throws(): void
    {
        $this->key = '';
        $steam = $this->steam([]);

        self::assertSame([], $steam->playerBans([self::ROBIN]));
        self::assertNull($steam->ownedGames(self::ROBIN));
        self::assertNull($steam->level(self::ROBIN));
        self::assertNull($steam->friends(self::ROBIN));
        self::assertSame([], $steam->getUsersInfo([self::ROBIN]));
        self::assertNull($steam->resolveSteamId('https://steamcommunity.com/id/robinwalker'));

        $state = $steam->freshness('level', self::ROBIN);

        self::assertSame(ExternalResult::UNAVAILABLE, $state?->status);
        self::assertSame('not_configured', $state?->reason);
        self::assertSame([], $this->requests);
        self::assertSame([], $this->spent);
    }

    public function test_a_steam_outage_never_looks_like_a_clean_player(): void
    {
        $steam = $this->steam([new Response(503), new Response(503)]);

        self::assertSame([], $steam->playerBans([self::ROBIN]));
        self::assertNull($steam->level(self::ROBIN));
        self::assertSame(ExternalResult::UNAVAILABLE, $steam->freshness('bans', self::ROBIN)?->status);
        self::assertSame([], $this->cacheKeys('extapi.steam.v1.'));
    }

    public function test_users_info_keeps_its_shape_for_existing_callers(): void
    {
        $steam = $this->steam([self::body(self::SUMMARIES), new Response(500), self::body(self::SUMMARIES)]);
        $robin = [
            'steamid' => self::ROBIN,
            'name' => 'Robin',
            'avatar' => 'https://avatars.steamstatic.com/f1dd_full.jpg',
            'profile' => 'https://steamcommunity.com/id/robinwalker/',
        ];

        $info = $steam->getUsersInfo(['STEAM_0:0:84901', self::GABE, 'garbage', '']);

        self::assertSame(['STEAM_0:0:84901' => $robin, self::GABE => []], $info);
        self::assertSame('/ISteamUser/GetPlayerSummaries/v0002/', $this->requests[0]->getUri()->getPath());

        SteamService::clearStaticCaches();

        self::assertSame($robin, $steam->getUserInfoImmediately(self::ROBIN));
        self::assertCount(1, $this->requests, 'The second read is served from the cache.');

        $steam->refreshUserInfo(self::ROBIN);

        self::assertSame($robin, $steam->getUserInfoImmediately(self::ROBIN), 'Steam is down: the old profile stays.');
        self::assertCount(2, $this->requests);
        self::assertSame($robin, $steam->getUserInfoImmediately(self::ROBIN));
        self::assertCount(2, $this->requests, 'Within one request the answer is not asked twice.');
    }

    public function test_deferred_user_info_is_batched_into_one_request(): void
    {
        $steam = $this->steam([self::body(self::SUMMARIES)]);
        $got = [];

        $steam
            ->getUserInfo(self::ROBIN)
            ->then(static function ($info) use (&$got): void {
                $got['robin'] = $info;
            });
        $steam
            ->getUserName(self::GABE)
            ->then(static function ($name) use (&$got): void {
                $got['gabe'] = $name;
            });

        self::assertSame([], $this->requests);

        $steam->flushBatch();

        self::assertCount(1, $this->requests);
        self::assertSame('Robin', $got['robin']['name']);
        self::assertArrayHasKey('gabe', $got);
        self::assertNull($got['gabe'], 'An unknown player resolves empty, as before.');

        $again = $steam->getUserInfo(self::ROBIN);

        self::assertInstanceOf(FulfilledPromise::class, $again);
        self::assertSame(self::ROBIN, $again->wait()['steamid']);
    }

    public function test_a_vanity_address_is_resolved_once_and_a_miss_is_remembered_briefly(): void
    {
        $steam = $this->steam([
            self::body('{"response":{"steamid":"76561197960435530","success":1}}'),
            self::body('{"response":{"success":42,"message":"No match"}}'),
            self::body('{"response":{"steamid":"76561197960287930","success":1}}'),
        ]);

        self::assertSame(self::ROBIN, $steam->resolveSteamId(self::ROBIN));
        self::assertSame([], $this->requests, 'A SteamID needs no lookup.');

        self::assertSame(self::ROBIN, $steam->resolveSteamId('https://steamcommunity.com/id/RobinWalker'));
        self::assertSame(self::ROBIN, $steam->resolveSteamId('https://steamcommunity.com/id/robinwalker/'));
        self::assertCount(1, $this->requests);
        parse_str($this->requests[0]->getUri()->getQuery(), $query);
        self::assertSame('robinwalker', $query['vanityurl']);

        self::assertNull($steam->resolveSteamId('https://steamcommunity.com/id/nobodyhere'));
        self::assertNull($steam->resolveSteamId('https://steamcommunity.com/id/nobodyhere'));
        self::assertCount(2, $this->requests);

        $this->now += 301;

        self::assertSame(self::GABE, $steam->resolveSteamId('https://steamcommunity.com/id/nobodyhere'));
    }

    /** @param list<mixed> $responses */
    private function steam(array $responses): SteamService
    {
        $api = $this->api($responses, register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
            $registry,
            fn(): string => $this->key,
        ));

        return new SteamService($this->key, $api);
    }

    private static function body(string $json): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], $json);
    }
}
