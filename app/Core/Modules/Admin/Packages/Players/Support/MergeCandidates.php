<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;

/**
 * Other players sharing a normalized name: a cheap heuristic, not an identity match.
 */
final class MergeCandidates
{
    /**
     * @return list<array{id: int, name: string, steam: string}>
     */
    public static function forPlayer(Player $player, int $limit = 5): array
    {
        if ($player->name === null || trim($player->name) === '') {
            return [];
        }

        $matches = rep(Player::class)
            ->select()
            ->where('name', $player->name)
            ->where('id', '!=', $player->id)
            ->limit($limit)
            ->fetchAll();

        $steam = [];
        $ids = array_values(array_map(static fn(Player $p): int => $p->id, $matches));
        $identities = $ids === []
            ? []
            : PlayerIdentity::query()
                ->where('player_id', 'IN', new Parameter($ids))
                ->where('type', PlayerIdentity::TYPE_STEAM)
                ->load('player')
                ->fetchAll();
        foreach ($identities as $identity) {
            $steam[$identity->player->id] ??= $identity->externalRef;
        }

        $out = [];
        foreach ($matches as $candidate) {
            $out[] = [
                'id' => $candidate->id,
                'name' => $candidate->name ?? '#' . $candidate->id,
                'steam' => $steam[$candidate->id] ?? '—',
            ];
        }

        return $out;
    }
}
