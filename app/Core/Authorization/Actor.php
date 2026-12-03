<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;

/**
 * Who acts in this request, for checks an API key may reach too: the key of an `/api/v1` call (its own permissions,
 * its owner's rank), otherwise the signed-in account. Ranks are compared by {@see RankRule}.
 */
final class Actor
{
    public static function can(string $permission): bool
    {
        $key = ApiActor::current();

        return $key !== null ? $key->hasPermission($permission) : user()->can($permission);
    }

    /** The account a write is attributed to: the signed-in one, or the key's owner. Null when there is none. */
    public static function account(): ?User
    {
        $key = ApiActor::current();

        return $key !== null ? $key->owner() : user()->getCurrentUser();
    }

    /** The rank a new role stays below; null when nobody with a rank acts. */
    public static function rank(): ?int
    {
        $key = ApiActor::current();

        if ($key !== null) {
            return $key->ownerRank();
        }

        return user()->getCurrentUser() !== null ? user()->getHighestPriority() : null;
    }

    /** Their own account, or one they outrank while holding every permission it has. */
    public static function mayEditAccount(User $target): bool
    {
        $key = ApiActor::current();

        if ($key === null) {
            return user()->canEditUser($target);
        }

        if ($key->ownerId !== null && $key->ownerId === $target->id) {
            return true;
        }

        return $key->outranks(
            user()->getHighestPriority($target),
            array_map(static fn($held): string => (string) $held->name, $target->getPermissions()),
        );
    }

    /** A role below the actor's rank; granting, revoking, moving or deleting it also takes every permission it has. */
    public static function mayManageRole(Role $role, bool $holdingItsPermissions = true): bool
    {
        $permissions = $holdingItsPermissions ? RolePolicy::permissionNames($role) : [];
        $key = ApiActor::current();

        if ($key !== null) {
            return $key->outranks($role->priority, $permissions);
        }

        return RankRule::allows(user()->can(...), user()->getHighestPriority(), $role->priority, $permissions);
    }
}
