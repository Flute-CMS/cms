<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Steam\Concerns;

use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Integrations\Steam\SteamGame;
use InvalidArgumentException;
use Throwable;
use xPaw\Steam\SteamID;

/** One player's data block from the Steam Web API; the host is SteamApi (its request tables, `$api`, `$seen`, TTLs). */
trait RequestsSteamBlocks
{
    /** @return array<array-key, mixed>|null the answer; null = hidden, unavailable or not a SteamID */
    private function block(string $block, string $steamId): ?array
    {
        $steam64 = self::steam64($steamId);

        if ($steam64 === null) {
            return null;
        }

        [$path, $query, $hidden] = self::SINGLES[$block];
        $ask = fn(): ExternalResult => $this->api->get(
            'steam',
            $path,
            ['steamid' => $steam64] + $query,
            $this->ttl($block),
            [],
            $this->negativeTtl($block),
            $this->config['stale_ttl'] ?? null,
            $hidden,
        );

        $result = $ask();
        // 401/403 from a key nobody has seen work yet: one check of the key decides between hidden and refused.
        if ($result->reason === 'key_unverified' && $this->checkKey() === null) {
            $result = $ask();
        }

        return ( $this->seen[$block][$steam64] = $result )->ok() ? $result->data : null;
    }

    /** Any SteamID notation → SteamID64; null = not a player's SteamID. */
    private static function steam64(string $steamId): ?string
    {
        try {
            $id = new SteamID(trim($steamId));

            return $id->IsValid() ? $id->ConvertToUInt64() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, scalar>}|null path, id parameter, extra query; null = inventory
     */
    private function requestOf(string $block): ?array
    {
        return match (true) {
            isset(self::LISTS[$block]) => [self::LISTS[$block][0], 'steamids', []],
            isset(self::SINGLES[$block]) => [self::SINGLES[$block][0], 'steamid', self::SINGLES[$block][1]],
            $block === 'inventory' => null,
            default => throw new InvalidArgumentException("Unknown Steam data block [{$block}]."),
        };
    }

    /**
     * @param array<array-key, mixed>|null $data
     *
     * @return list<SteamGame>|null
     */
    private static function games(?array $data): ?array
    {
        return $data === null
            ? null
            : array_map(
                static fn(array $game): SteamGame => new SteamGame(
                    (int) ( $game['appid'] ?? 0 ),
                    isset($game['name']) ? (string) $game['name'] : null,
                    (int) ( $game['playtime_forever'] ?? 0 ),
                    (int) ( $game['playtime_2weeks'] ?? 0 ),
                ),
                array_values((array) ( $data['response']['games'] ?? [] )),
            );
    }
}
