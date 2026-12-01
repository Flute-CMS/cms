<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers\Valve;

use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;

final class A2SResultMapper
{
    private const APP_CSGO = 730;

    private const APP_RUST = 252490;

    private const APP_DAYZ = 221100;

    private const APP_SQUAD = 393380;

    private const APP_SOULMASK = 2646460;

    /** A player connected longer than this is a stuck slot or a fake entry. */
    private const MAX_SESSION_SECONDS = 86400 * 7;

    /**
     * @param array<string, mixed> $info
     * @param ?list<array{name: string, score: int, time: float}> $players
     * @param array<string, string> $rules
     */
    public static function map(array $info, ?array $players = null, array $rules = []): QueryResult
    {
        $result = new QueryResult();
        $appId = (int) ( $info['app_id'] ?? 0 );

        $result->online = true;
        $result->hostname = GameText::utf8((string) ( $info['hostname'] ?? '' ));
        $result->map = GameText::utf8((string) ( $info['map'] ?? '' ));
        // A2S counts bots as players; online means people.
        $result->players = max(0, (int) ( $info['players'] ?? 0 ) - (int) ( $info['bots'] ?? 0 ));
        $result->maxPlayers = (int) ( $info['max_players'] ?? 0 );
        $result->bots = isset($info['bots']) ? (int) $info['bots'] : null;
        $result->password = isset($info['password']) ? (bool) $info['password'] : null;
        $result->secure = isset($info['vac']) ? (bool) $info['vac'] : null;
        $result->version = isset($info['version']) ? (string) $info['version'] : null;
        $result->mode = isset($info['description']) ? GameText::utf8((string) $info['description']) : null;
        $result->game = $appId > 0 ? (string) $appId : (string) ( $info['game_id'] ?? $info['folder'] ?? '' );
        $result->tags = GameText::tags((string) ( $info['keywords'] ?? '' ));

        if ($appId === self::APP_RUST) {
            self::applyRustTags($result);
        }

        if ($appId === self::APP_DAYZ) {
            foreach ($result->tags as $tag) {
                if (preg_match('/^lqs(\d+)$/', $tag, $m)) {
                    $result->queue = (int) $m[1];
                }
            }
        }

        if ($appId === self::APP_SQUAD && isset($rules['Password_b'])) {
            $result->password = $rules['Password_b'] === 'true';
        }

        if ($appId === self::APP_SOULMASK && isset($rules['NO_s'])) {
            $result->version = $rules['NO_s'];
        }

        // The player list does not tell bots from people: with nobody but bots it stays empty.
        if ($players !== null && ( $result->players > 0 || ( $result->bots ?? 0 ) === 0 )) {
            $result->playersData = self::players($players, $appId);
        }

        $result->additional = $info + ( $rules !== [] ? ['rules' => $rules] : [] );

        return $result;
    }

    /**
     * Rust caps the byte fields at 255: the real numbers ride in tags (mp = max, cp = current, qp = queue).
     */
    private static function applyRustTags(QueryResult $result): void
    {
        foreach ($result->tags as $tag) {
            if (!preg_match('/^(mp|cp|qp)(\d+)$/', $tag, $m)) {
                continue;
            }

            match ($m[1]) {
                'mp' => $result->maxPlayers = (int) $m[2],
                'cp' => $result->players = (int) $m[2],
                'qp' => $result->queue = (int) $m[2],
            };
        }
    }

    /**
     * @param list<array{name: string, score: int, time: float}> $players
     * @return list<array{name: string, score: int, time: float}>
     */
    private static function players(array $players, int $appId): array
    {
        $kept = [];

        foreach ($players as $player) {
            $name = GameText::utf8(trim($player['name']));

            // Hidden player lists pad with empty names; CS:GO adds a fake "Max Players" bot.
            if ($name === '' || $appId === self::APP_CSGO && $name === 'Max Players') {
                continue;
            }

            if (!( $player['time'] >= 0 && $player['time'] <= self::MAX_SESSION_SECONDS )) {
                continue;
            }

            $kept[] = ['name' => $name, 'score' => $player['score'], 'time' => $player['time']];
        }

        return $kept;
    }
}
