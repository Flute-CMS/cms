<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization\Policies;

use Flute\Core\Authorization\Contracts\PolicySession;
use Flute\Core\Authorization\RankRule;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;

/**
 * Per-record policy for Role: `admin.boss`, or a role below the actor's highest role priority, may be managed ({@see RankRule}).
 */
final class RolePolicy
{
    public function __construct(
        private readonly PolicySession $users,
    ) {
    }

    public function create(User $actor, object $record): bool
    {
        return $this->canManage($actor, $record);
    }

    public function update(User $actor, object $record): bool
    {
        return $this->canManage($actor, $record);
    }

    public function delete(User $actor, object $record): bool
    {
        return $this->canManage($actor, $record, true);
    }

    /** Moving a role moves the rank of everyone holding it, so it takes holding all of its permissions, like delete. */
    public function reorder(User $actor, object $record): bool
    {
        return $this->canManage($actor, $record, true);
    }

    private function canManage(User $actor, object $record, bool $holdingItsPermissions = false): bool
    {
        if (!$record instanceof Role) {
            return false;
        }

        // The delegate compares against the current session user; fail closed
        // if the evaluated actor is not that user (mirrors UserPolicy).
        if (!$this->actorIsCurrentUser($actor)) {
            return false;
        }

        return RankRule::allows(
            $this->users->can(...),
            $this->users->getHighestPriority(),
            $record->priority,
            $holdingItsPermissions ? self::permissionNames($record) : [],
        );
    }

    /** @return list<string> */
    public static function permissionNames(Role $role): array
    {
        $names = [];

        foreach ($role->permissions as $permission) {
            $name = is_object($permission) ? $permission->name ?? null : $permission;

            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    private function actorIsCurrentUser(User $actor): bool
    {
        $currentUser = $this->users->getCurrentUser();

        return $currentUser !== null && isset($actor->id, $currentUser->id) && $actor->id === $currentUser->id;
    }
}
