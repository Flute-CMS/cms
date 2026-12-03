<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;

/** The accounts of a player answer the same pairs as the players of an account (PlayerService::playersOf). */
final class PlayerAccounts
{
    /** @return list<User> the account holding the player and those whose Steam login is one of its ids, with roles */
    public static function of(Player $player): array
    {
        $ids = [];
        $linked = PlayerService::linkedUser($player);
        if ($linked instanceof User) {
            $ids[] = $linked->id;
        }
        $steam = isset($player->id)
            ? array_column(
                db()
                    ->select('external_ref')
                    ->from('player_identities')
                    ->where(['player_id' => $player->id, 'type' => PlayerIdentity::TYPE_STEAM])
                    ->fetchAll(),
                'external_ref',
            )
            : [];
        $ids = array_values(array_unique([...$ids, ...array_values(self::bySteam($steam))]));

        return (
            $ids === []
                ? []
                : array_values(User::query()->where('id', 'IN', new Parameter($ids))->load('roles')->fetchAll())
        );
    }

    /**
     * @param list<string> $steamIds
     * @return array<string, int> Steam id => the account that signs in with it
     */
    public static function bySteam(array $steamIds): array
    {
        $steamIds = array_values(array_unique(array_map('strval', $steamIds)));
        if ($steamIds === []) {
            return [];
        }
        $owners = [];
        foreach (db()
            ->select('usn.user_id', 'usn.value')
            ->from('user_social_networks AS usn')
            ->innerJoin('social_networks', 'sn')
            ->on('sn.id', 'usn.socialNetwork_id')
            ->where('sn.key', 'Steam')
            ->where('usn.value', 'IN', new Parameter($steamIds))
            ->fetchAll() as $row) {
            $owners[(string) $row['value']] = (int) $row['user_id'];
        }

        return $owners;
    }
}
