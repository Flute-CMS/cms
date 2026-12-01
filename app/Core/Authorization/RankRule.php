<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

/**
 * Who may act on a ranked target (a role, an account): `admin.boss`, or an actor holding every permission
 * of the target and strictly above its rank. The admin, the assistant and API keys all decide through it.
 */
final class RankRule
{
    /**
     * @param callable(string): bool $can
     * @param iterable<string> $targetPermissions
     */
    public static function allows(callable $can, int $ownRank, int $targetRank, iterable $targetPermissions = []): bool
    {
        if ($can('admin.boss')) {
            return true;
        }

        foreach ($targetPermissions as $permission) {
            if ($permission !== '' && !$can($permission)) {
                return false;
            }
        }

        return $ownRank > $targetRank;
    }
}
