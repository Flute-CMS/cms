<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\SteamService;
use Throwable;

/**
 * Faces for a list of players in one pass: the site account's avatar, else the Steam one
 * when its summary is already cached. Never asks Steam — a miss is the kit's fallback.
 */
final class PlayerAvatars
{
    private const STEAM_STOCK = 'fef49e7fa7e1997310d705b2a6158ff8dc1cdfeb';

    public function __construct(
        private readonly SteamService $steam,
    ) {
    }

    /**
     * @param list<int> $playerIds
     * @return array<int, array{name: string, src: ?string}> existing players only
     */
    public function of(array $playerIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $playerIds),
            static fn(int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $faces = [];
        // Players the list already loaded (with their identities, often) are not read again.
        $players = [];
        $heap = orm()->getHeap();
        $role = orm()->resolveRole(Player::class);
        foreach ($ids as $id) {
            $held = $heap->find($role, ['id' => $id]);
            if ($held instanceof Player) {
                $players[] = $held;
            }
        }
        $missing = array_values(array_diff($ids, array_map(static fn(Player $p): int => (int) $p->id, $players)));
        if ($missing !== []) {
            array_push($players, ...Player::query()->where('id', 'IN', new Parameter($missing))->fetchAll());
        }
        foreach ($players as $player) {
            $faces[$player->id] = [
                'name' =>
                    $player->name !== null && $player->name !== ''
                        ? $player->name
                        : __('profile.player.title') . ' #' . $player->id,
                'src' => null,
            ];
        }

        $accounts = [];
        $steam = [];
        $identities = db()
            ->select('player_id', 'type', 'external_ref')
            ->from('player_identities')
            ->where('player_id', 'IN', new Parameter($ids))
            ->where('type', 'IN', new Parameter([PlayerIdentity::TYPE_USER, PlayerIdentity::TYPE_STEAM]))
            ->run()
            ->fetchAll();
        foreach ($identities as $identity) {
            $playerId = (int) $identity['player_id'];
            $ref = (string) $identity['external_ref'];
            if ($identity['type'] === PlayerIdentity::TYPE_STEAM) {
                $steam[$playerId] ??= $ref;
            } elseif (ctype_digit($ref)) {
                $accounts[(int) $ref] = $playerId;
            }
        }

        if ($accounts !== []) {
            foreach (User::query()
                ->where('id', 'IN', new Parameter(array_keys($accounts)))
                ->fetchAll() as $user) {
                if (!$user instanceof User) {
                    continue;
                }
                $playerId = $accounts[$user->id];
                if (isset($faces[$playerId])) {
                    $faces[$playerId]['src'] = $user->getAvatarUrl();
                }
            }
        }

        foreach ($steam as $playerId => $steamId) {
            if (isset($faces[$playerId]) && $faces[$playerId]['src'] === null) {
                $faces[$playerId]['src'] = $this->cachedSteam((string) $steamId);
            }
        }

        return $faces;
    }

    private function cachedSteam(string $steamId): ?string
    {
        try {
            $row = $this->steam->freshness('summary', $steamId)?->data;
        } catch (Throwable) {
            return null;
        }

        $url = is_array($row) ? $row['avatarmedium'] ?? $row['avatarfull'] ?? $row['avatar'] ?? null : null;

        // Steam's stock «?» picture is no face: the kit's initial reads better than a row of them.
        return is_string($url) && str_starts_with($url, 'https://') && !str_contains($url, self::STEAM_STOCK)
            ? $url
            : null;
    }
}
