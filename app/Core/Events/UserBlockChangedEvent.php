<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

/**
 * An account was blocked or unblocked and the change is stored. A block that simply runs out is not announced: read User::isBlocked() instead.
 */
final class UserBlockChangedEvent extends Event
{
    public const NAME = 'flute.user.block_changed';

    public function __construct(
        public readonly User $user,
        public readonly bool $blocked,
    ) {
    }

    /**
     * A block ends everything that acts as the account. Call it after the commit: inside a transaction the sign-ins
     * are not ended. Fail-soft: the block is committed, a listener must not undo that.
     */
    public static function announce(User $user, bool $blocked): void
    {
        if ($blocked) {
            try {
                auth()->revokeSignIns($user);
            } catch (Throwable $e) {
                logs()->error('Ending the sessions of a blocked account failed: ' . $e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        try {
            BanCheckMiddleware::forgetAddresses($user);
        } catch (Throwable $e) {
            logs()->warning('Forgetting the cached address verdicts failed: ' . $e->getMessage());
        }

        try {
            events()->dispatch(new self($user, $blocked), self::NAME);
        } catch (Throwable $e) {
            logs()->error('Block change listener failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
