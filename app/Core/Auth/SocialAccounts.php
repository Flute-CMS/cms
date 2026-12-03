<?php

declare(strict_types = 1);

namespace Flute\Core\Auth;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;

/**
 * Read-only social accounts linked to site accounts; `$provider` is the network key (`Discord`, `Steam`). Tokens are never returned.
 */
final class SocialAccounts
{
    /** The site account that linked this external id; temporary accounts do not count. */
    public function userBy(string $provider, string $externalId): ?User
    {
        if ($provider === '' || $externalId === '') {
            return null;
        }

        $link = UserSocialNetwork::query()
            ->load('user')
            ->where('user.isTemporary', false)
            ->where(['socialNetwork.key' => $provider, 'value' => $externalId])
            ->fetchOne();

        return $link instanceof UserSocialNetwork ? $link->user : null;
    }

    public function externalId(User $user, string $provider): ?string
    {
        return $this->externalIds([$user->id], $provider)[$user->id] ?? null;
    }

    /**
     * One read for a whole list.
     *
     * @param list<int> $userIds
     * @return array<int, string> user id => external id; users without the network are absent
     */
    public function externalIds(array $userIds, string $provider): array
    {
        $userIds = array_values(array_unique(array_map(intval(...), $userIds)));
        if ($userIds === [] || $provider === '') {
            return [];
        }

        $links = UserSocialNetwork::query()
            ->load('user')
            ->where('socialNetwork.key', $provider)
            ->where('user.id', 'IN', new Parameter($userIds))
            ->fetchAll();

        $ids = [];
        foreach ($links as $link) {
            $ids[$link->user->id] = $link->value;
        }

        return $ids;
    }
}
