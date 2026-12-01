<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Steam;

use Closure;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Integrations\Steam\Concerns\RequestsSteamBlocks;
use InvalidArgumentException;

/**
 * Steam data blocks over the shared transport. Every block has its own lifetime;
 * a hidden profile is `null` (remembered as missing), never an empty list, and a
 * Steam outage is `null` too — freshness() tells the two apart.
 */
class SteamApi
{
    use RequestsSteamBlocks;

    public const BLOCKS = ['summary', 'bans', 'games', 'recent', 'level', 'friends', 'groups', 'inventory'];

    private const TTL = [
        'summary' => 604800,
        'vanity' => 604800,
        'bans' => 21600,
        'games' => 86400,
        'recent' => 21600,
        'level' => 86400,
        'friends' => 21600,
        'groups' => 3600,
        'inventory' => 3600,
    ];

    private const NEGATIVE_TTL = [
        'summary' => 300,
        'vanity' => 300,
        'bans' => 3600,
        'games' => 21600,
        'recent' => 21600,
        'level' => 21600,
        'friends' => 21600,
        'groups' => 3600,
        'inventory' => 3600,
    ];

    /** block => [path, the field of a row that holds its SteamID] */
    private const LISTS = [
        'summary' => ['ISteamUser/GetPlayerSummaries/v0002/', 'steamid'],
        'bans' => ['ISteamUser/GetPlayerBans/v1/', 'SteamId'],
    ];

    /** block => [path, extra query, statuses that mean "hidden by the owner"] */
    private const SINGLES = [
        'games' => [
            'IPlayerService/GetOwnedGames/v1/',
            ['include_appinfo' => 1, 'include_played_free_games' => 1],
            null,
        ],
        'recent' => ['IPlayerService/GetRecentlyPlayedGames/v1/', [], null],
        'level' => ['IPlayerService/GetSteamLevel/v1/', [], null],
        'friends' => ['ISteamUser/GetFriendList/v1/', ['relationship' => 'friend'], [401, 404]],
        'groups' => ['ISteamUser/GetUserGroupList/v1/', [], [403, 404]],
    ];

    private const KEY_CHECK_ACCOUNT = '76561197960287930';

    private const MAY_HIDE = ['ISteamUser/GetFriendList/v1/', 'ISteamUser/GetUserGroupList/v1/'];

    /** A group's address and settings carry this 64-bit form; the API answers with the short gid. */
    private const GROUP_ID_BASE = 103582791429521408;

    /** @var array<string, array<string, ExternalResult>> what this request has seen, per block and SteamID */
    private array $seen = [];

    /**
     * @param array{ttl?: array<string, int>, negative_ttl?: array<string, int>, stale_ttl?: int} $config
     */
    public function __construct(
        protected readonly ExternalApi $api,
        private readonly array $config = [],
    ) {
    }

    /**
     * @param Closure(): string $key the site's Steam Web API key; empty = not set up
     * @param string|list<string>|Closure|null $proxy
     * @param ?SteamKeys $keys the main key and the reserve ones; null = `$key` alone
     */
    public static function register(
        ExternalApiRegistry $registry,
        Closure $key,
        mixed $proxy = null,
        ?SteamKeys $keys = null,
    ): void {
        $keys ??= new SteamKeys(static fn(): array => [(string) $key()]);

        $registry->register(
            'steam',
            'https://api.steampowered.com',
            static function () use ($keys): ?array {
                $value = $keys->current();

                return $value === '' ? null : ['query' => ['key' => $value]];
            },
            [
                'rate' => ['limit' => 90000, 'per' => 86400],
                'per_ip' => ['limit' => 30, 'per' => 60],
                'concurrency' => 4,
                'proxy' => $proxy,
                'judge' => static fn(array $auth, int $status, string $path): ?string => $keys->judge(
                    (string) ( $auth['query']['key'] ?? '' ),
                    $status,
                    in_array($path, self::MAY_HIDE, true),
                ),
                // An open library answers {"response":{}} too while Steam struggles: no game_count, nothing remembered.
                // ponytail: a hidden library looks the same and is asked again on every cold read; give it a short
                // negative memory if that ever eats the budget.
                'unavailable' => static fn(array $data, string $path): ?string => str_contains($path, 'GetOwnedGames')
                    && is_array($data['response'] ?? null)
                    && !array_key_exists('game_count', $data['response'])
                        ? 'empty_response'
                        : null,
                // A hidden level or group list answers 200 with nothing inside.
                'empty' => static function (array $data): bool {
                    $response = $data['response'] ?? null;

                    return (
                        is_array($response)
                        && (
                            $response === []
                            || array_key_exists('success', $response)
                            && !in_array($response['success'], [1, true], true)
                        )
                    );
                },
            ],
        );

        $registry->register('steam_community', 'https://steamcommunity.com', null, [
            'rate' => ['limit' => 200, 'per' => 300],
            'per_ip' => ['limit' => 5, 'per' => 60],
            'concurrency' => 1,
            'proxy' => $proxy,
            'missing_statuses' => [403, 404],
        ]);
    }

    /**
     * One request that is never answered from the cache, to tell whether a key works.
     *
     * @param ?string $key this key; null = the one the next request would use
     * @return ?string null = Steam accepted the key, else the transport's reason
     */
    public function checkKey(?string $key = null): ?string
    {
        [$path] = self::SINGLES['level'];
        $query = ['steamid' => self::KEY_CHECK_ACCOUNT];
        $as = $key === null ? [] : ['query' => ['key' => $key]];

        $this->api->forget('steam', $path, $query, $as);

        return $this->api->get('steam', $path, $query, 1, [], 1, 0, null, $as)->reason;
    }

    /**
     * The player's row of GetPlayerSummaries as Steam sends it.
     *
     * @return array<string, mixed>|null null = Steam knows no such account, or is unavailable
     */
    public function summary(string $steamId): ?array
    {
        $steam64 = self::steam64($steamId);
        $result = $steam64 === null ? null : $this->rows('summary', [$steam64])[$steam64] ?? null;

        return $result?->ok() ? (array) $result->data : null;
    }

    /**
     * @param list<string> $steamIds any SteamID format, any number: misses go out 100 per request
     *
     * @return array<array-key, SteamBans> keyed by SteamID64; players Steam did not answer for are absent
     */
    public function playerBans(array $steamIds): array
    {
        $bans = [];

        foreach ($this->rows('bans', $steamIds) as $steam64 => $result) {
            if ($result->ok()) {
                $row = (array) $result->data;
                $bans[$steam64] = new SteamBans(
                    (bool) ( $row['VACBanned'] ?? false ),
                    (int) ( $row['NumberOfVACBans'] ?? 0 ),
                    (int) ( $row['NumberOfGameBans'] ?? 0 ),
                    (int) ( $row['DaysSinceLastBan'] ?? 0 ),
                    (bool) ( $row['CommunityBanned'] ?? false ),
                    (string) ( $row['EconomyBan'] ?? 'none' ),
                );
            }
        }

        return $bans;
    }

    /**
     * @param ?int $appId only this game
     *
     * @return list<SteamGame>|null null = hidden by the owner, or Steam is unavailable
     */
    public function ownedGames(string $steamId, ?int $appId = null): ?array
    {
        $games = self::games($this->block('games', $steamId));

        return $games === null || $appId === null
            ? $games
            : array_values(array_filter($games, static fn(SteamGame $game): bool => $game->appId === $appId));
    }

    /** Minutes in the game; 0 = not played, null = hidden or unavailable. */
    public function playtimeMinutes(string $steamId, int $appId): ?int
    {
        $games = $this->ownedGames($steamId, $appId);

        return $games === null ? null : $games[0]->minutesTotal ?? 0;
    }

    /** @return list<SteamGame>|null */
    public function recentGames(string $steamId): ?array
    {
        return self::games($this->block('recent', $steamId));
    }

    public function level(string $steamId): ?int
    {
        $level = $this->block('level', $steamId)['response']['player_level'] ?? null;

        return is_numeric($level) ? (int) $level : null;
    }

    /** @return list<string>|null SteamID64 of every friend; null = the list is hidden or unavailable */
    public function friends(string $steamId): ?array
    {
        $data = $this->block('friends', $steamId);

        return $data === null
            ? null
            : array_map('strval', array_column((array) ( $data['friendslist']['friends'] ?? [] ), 'steamid'));
    }

    /** @return list<string>|null 64-bit ids of the community groups; null = hidden or unavailable */
    public function groups(string $steamId): ?array
    {
        $data = $this->block('groups', $steamId);

        return $data === null
            ? null
            : array_map(
                static fn(mixed $gid): string => (string) ( self::GROUP_ID_BASE + (int) $gid ),
                array_column((array) ( $data['response']['groups'] ?? [] ), 'gid'),
            );
    }

    /** The raw community inventory: assets and descriptions as Steam sends them. */
    public function inventory(string $steamId, int $appId, int $contextId = 2): ExternalResult
    {
        $steam64 = self::steam64($steamId);

        if ($steam64 === null) {
            return new ExternalResult(ExternalResult::MISSING);
        }

        return $this->seen['inventory'][$steam64] = $this->api->get(
            'steam_community',
            "inventory/{$steam64}/{$appId}/{$contextId}",
            ['l' => 'english', 'count' => 1000],
            $this->ttl('inventory'),
            ["steam.inventory.{$steam64}"],
            $this->negativeTtl('inventory'),
            $this->config['stale_ttl'] ?? null,
        );
    }

    /**
     * Make the next read of the block ask Steam again. The old answer stays as the
     * stale copy, so a failed re-read still shows it. Asks nothing itself.
     *
     * @throws InvalidArgumentException for an unknown block
     */
    public function refresh(string $block, string $steamId): void
    {
        $request = $this->requestOf($block);
        $steam64 = self::steam64($steamId);

        if ($steam64 === null) {
            return;
        }

        unset($this->seen[$block][$steam64]);

        if ($request === null) {
            // An inventory is one record per game: all of them go, without a stale copy.
            $this->api->forgetTag("steam.inventory.{$steam64}");

            return;
        }

        $this->api->expire('steam', $request[0], [$request[1] => $steam64] + $request[2]);
    }

    /**
     * State of the block's last answer — for "data as of …", "outdated" and
     * "temporarily unavailable". null = never asked.
     *
     * @throws InvalidArgumentException for an unknown block
     */
    public function freshness(string $block, string $steamId): ?ExternalResult
    {
        $request = $this->requestOf($block);
        $steam64 = self::steam64($steamId);

        if ($steam64 === null) {
            return null;
        }

        if (isset($this->seen[$block][$steam64]) || $request === null) {
            return $this->seen[$block][$steam64] ?? null;
        }

        return $this->api->cached('steam', $request[0], [$request[1] => $steam64] + $request[2], $this->ttl($block));
    }

    /**
     * @param list<string> $steamIds
     *
     * @return array<array-key, ExternalResult> keyed by SteamID64, `data` = the player's row
     */
    protected function rows(string $block, array $steamIds): array
    {
        [$path, $idField] = self::LISTS[$block];
        $steam64s = array_filter(array_map(static fn(mixed $id): ?string => self::steam64((string) $id), $steamIds));

        $results = $this->api->batch(
            'steam',
            $path,
            'steamids',
            array_values($steam64s),
            $this->ttl($block),
            static fn(array $data): array => array_column(
                (array) ( $data['response']['players'] ?? $data['players'] ?? [] ),
                null,
                $idField,
            ),
            negativeTtl: $this->negativeTtl($block),
            staleTtl: $this->config['stale_ttl'] ?? null,
        );

        foreach ($results as $steam64 => $result) {
            $this->seen[$block][(string) $steam64] = $result;
        }

        return $results;
    }

    protected function ttl(string $block): int
    {
        return (int) ( $this->config['ttl'][$block] ?? self::TTL[$block] );
    }

    protected function negativeTtl(string $block): int
    {
        return (int) ( $this->config['negative_ttl'][$block] ?? self::NEGATIVE_TTL[$block] );
    }
}
