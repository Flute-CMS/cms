<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

/** A user turned two-factor protection on or off; the change is already stored. */
final class UserTwoFactorChangedEvent extends Event
{
    public const NAME = 'flute.user.two_factor_changed';

    public function __construct(
        public readonly User $user,
        public readonly bool $enabled,
    ) {
    }

    /** Fail-soft: the setting is committed, a listener must not undo that. */
    public static function announce(User $user, bool $enabled): void
    {
        try {
            events()->dispatch(new self($user, $enabled), self::NAME);
        } catch (Throwable $e) {
            logs()->warning('Two-factor change listener failed for user #' . $user->id . ': ' . $e->getMessage());
        }
    }
}
