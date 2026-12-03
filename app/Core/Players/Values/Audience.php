<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;

/**
 * Who a contributed line, tab, badge or action is for.
 */
final class Audience
{
    public const PUBLIC = 'public';
    public const OWNER = 'owner';
    public const STAFF = 'staff';

    /** An unknown value is treated as staff-only. */
    public static function allows(string $visibility, bool $owner, bool $staff): bool
    {
        return match ($visibility) {
            self::PUBLIC => true,
            self::OWNER => $owner || $staff,
            default => $staff,
        };
    }

    /**
     * The viewer's own gate: honours the superuser right for the signed-in user.
     *
     * @return callable(string): bool
     */
    public static function gate(?User $viewer): callable
    {
        return Actor::fromUser($viewer)->can(...);
    }

    /** @param callable(string): bool $can */
    public static function isStaff(callable $can): bool
    {
        return $can('admin.users.view') || $can('admin.users');
    }

    public static function isOwner(?User $viewer, ?User $owner): bool
    {
        return $viewer !== null && $owner !== null && isset($viewer->id, $owner->id) && $viewer->id === $owner->id;
    }
}
