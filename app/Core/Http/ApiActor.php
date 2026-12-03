<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Flute\Core\Authorization\RankRule;
use Flute\Core\Database\Entities\User;

/**
 * Authenticated API-key actor.
 *
 * Built by TokenMiddleware from the resolved ApiKey.
 */
final class ApiActor
{
    public const REQUEST_ATTRIBUTE = 'api_actor';

    /**
     * @param array<int, string> $permissions permission names attached to the API key
     * @param list<string> $scopes granular API scopes granted to the key (e.g. 'users:read')
     */
    public function __construct(
        public readonly int $keyId,
        public readonly array $permissions,
        public readonly string $name,
        public readonly array $scopes = [],
        public readonly ?int $ownerId = null,
    ) {
    }

    /** The key behind this request, null when it was not authenticated by one. */
    public static function current(): ?self
    {
        $actor = request()->attributes->get(self::REQUEST_ATTRIBUTE);

        return $actor instanceof self ? $actor : null;
    }

    /**
     * The key may act on a target of $targetRank holding $targetPermissions: an `admin.boss` key always; a key without
     * a living owner never; otherwise {@see RankRule} with the key's permissions and its owner's rank.
     *
     * @param iterable<string> $targetPermissions
     */
    public function outranks(int $targetRank, iterable $targetPermissions = []): bool
    {
        if ($this->hasPermission('admin.boss')) {
            return true;
        }

        $rank = $this->ownerRank();

        return $rank !== null && RankRule::allows($this->hasPermission(...), $rank, $targetRank, $targetPermissions);
    }

    /**
     * The owner's highest role priority, read from the table past every memo: under the rank lock the read comes after
     * the lock was granted, so it sees a demotion committed before. Null when the key has no owner or the owner is gone.
     */
    public function ownerRank(): ?int
    {
        if (
            $this->ownerId === null
            || db()->select('id')->from('users')->where('id', $this->ownerId)->where('deleted_at', null)->count() === 0
        ) {
            return null;
        }

        return user()->rereadPriority($this->ownerId);
    }

    /** The account the key's writes are attributed to: its owner, while it exists. */
    public function owner(): ?User
    {
        $owner = $this->ownerId === null ? null : User::findByPK($this->ownerId);

        return $owner instanceof User && $owner->deletedAt === null ? $owner : null;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * Mirrors ApiKey::hasPermissionByName: admin.boss grants everything else.
     */
    public function hasPermission(string $permission): bool
    {
        if ($permission !== 'admin.boss' && in_array('admin.boss', $this->permissions, true)) {
            return true;
        }

        return in_array($permission, $this->permissions, true);
    }
}
