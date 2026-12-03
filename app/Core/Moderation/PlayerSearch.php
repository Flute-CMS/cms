<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Controllers\PlayerPageController;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Finds players by a game id in any notation or by nickname; returns the player rows only.
 */
final class PlayerSearch
{
    public const MIN_LENGTH = 2;

    public function __construct(
        private readonly PlayerService $players,
    ) {
    }

    /** `$typed` is a suggestion's id, a name or a game id. */
    public function chosen(string $typed): ?Player
    {
        $typed = trim($typed);
        if (ctype_digit($typed) && ( $byId = Player::findByPK((int) $typed) ) instanceof Player) {
            return $byId;
        }
        if ($typed === '') {
            return null;
        }

        return (
            Player::query()->where('name', $typed)->orderBy('lastSeenAt', 'DESC')->fetchOne() ?? $this->find(
                $typed,
                1,
            )[0] ?? null
        );
    }

    /** @return array<int|string, string> id => name for a bot option's suggestions; the recently seen while nothing is typed */
    public function choices(string $typed, int $limit = 25): array
    {
        $players = trim($typed) === ''
            ? Player::query()->orderBy('lastSeenAt', 'DESC')->limit($limit)->fetchAll()
            : $this->find($typed, $limit);
        $out = [];
        foreach ($players as $player) {
            $out[(string) $player->id] = (string) ( $player->name ?? '#' . $player->id );
        }

        return $out;
    }

    /** @return list<Player> */
    public function find(string $term, int $limit = 10): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $found = [];
        foreach (array_keys(PlayerPageController::PUBLIC_TYPES) as $type) {
            $ref = $this->players->normalizeRef(new IdentityRef($type, $term));
            $player = $ref === null ? null : $this->players->resolvePlayer($ref);
            if ($player instanceof Player) {
                $found[$player->id] = $player;
            }
        }
        if ($found !== []) {
            return array_values($found);
        }

        $like = '%' . addcslashes($term, '%_\\') . '%';

        return array_values([...Player::query()
            ->where('name', 'like', $like)
            ->orderBy('lastSeenAt', 'DESC')
            ->limit(max(1, min(25, $limit)))
            ->fetchAll()]);
    }
}
