<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;

/** Site accounts of a list of moderation records, read in one batch whatever its length. */
final class UserLookup
{
    public function __construct(
        private readonly PlayerService $players,
    ) {
    }

    /**
     * @param list<?int> $ids
     * @return array<int, User>
     */
    public function users(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $users = [];
        // Roles in the same go: a list of names (their colour, their tag) otherwise asks once per account.
        foreach ($ids === []
            ? []
            : User::query()->where('id', 'IN', new Parameter($ids))->load('roles')->fetchAll() as $user) {
            if ($user instanceof User) {
                $users[$user->id] = $user;
            }
        }

        return $users;
    }

    /**
     * The stored player of each account, for the player block of a record.
     *
     * @param list<?int> $userIds
     * @return array<int, int> user id => player id; an account that never got a player is absent
     */
    public function playerIds(array $userIds): array
    {
        $refs = [];
        foreach (array_unique(array_filter($userIds)) as $id) {
            $refs[$id] = new IdentityRef(PlayerIdentity::TYPE_USER, (string) $id);
        }

        $ids = [];
        foreach ($refs === [] ? [] : $this->players->resolveMany($refs) as $userId => $player) {
            if ($player !== null && isset($player->id)) {
                $ids[(int) $userId] = $player->id;
            }
        }

        return $ids;
    }

    /**
     * Recipients of one notification by the language their account is set to; the site's for the rest.
     *
     * @param list<int> $userIds
     * @return array<string, list<int>> locale => user ids
     */
    public static function byLocale(array $userIds): array
    {
        $default = (string) config('lang.locale', 'en');
        $groups = [];
        $rows = $userIds === []
            ? []
            : db()
                ->select('id', 'locale')
                ->from('users')
                ->where('id', 'IN', new Parameter(array_values($userIds)))
                ->fetchAll();
        foreach ($rows as $row) {
            $groups[(string) ( $row['locale'] ?: $default )][] = (int) $row['id'];
        }

        return $groups;
    }
}
