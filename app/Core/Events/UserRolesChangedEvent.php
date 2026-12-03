<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Flute\Core\Enums\RoleChangeCause;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

/**
 * A user's role set changed and is already stored. Re-timing a role the user already holds is not a change.
 */
final class UserRolesChangedEvent extends Event
{
    public const NAME = 'flute.user.roles_changed';

    /** @var list<self>|null what the running {@see self::after()} keeps back; null outside one */
    private static ?array $held = null;

    /**
     * @param list<int> $added   role ids
     * @param list<int> $removed role ids
     */
    public function __construct(
        public readonly User $user,
        public readonly array $added,
        public readonly array $removed,
        public readonly RoleChangeCause $cause,
    ) {
    }

    /**
     * Fail-soft: the roles are committed, a listener must not undo that. Inside {@see self::after()} it waits.
     *
     * @param list<int> $added
     * @param list<int> $removed
     */
    public static function announce(User $user, array $added, array $removed, RoleChangeCause $cause): void
    {
        if ($added === [] && $removed === []) {
            return;
        }

        $event = new self($user, $added, $removed, $cause);

        if (self::$held !== null) {
            self::$held[] = $event;

            return;
        }

        self::dispatch($event);
    }

    /**
     * Runs a write that stores role changes in a transaction of its own: what it announces reaches the listeners only
     * once it has returned, so after the commit and outside its locks, and never when it throws. Inside another
     * such write the outer one announces.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public static function after(callable $write): mixed
    {
        $outer = self::hold([]);

        try {
            $result = $write();
        } finally {
            $events = self::hold($outer) ?? [];
        }

        foreach ($events as $event) {
            if ($outer === null) {
                self::dispatch($event);
            } else {
                self::$held[] = $event;
            }
        }

        return $result;
    }

    /**
     * @param list<self>|null $next
     * @return list<self>|null what was held until now
     */
    private static function hold(?array $next): ?array
    {
        $held = self::$held;
        self::$held = $next;

        return $held;
    }

    private static function dispatch(self $event): void
    {
        try {
            events()->dispatch($event, self::NAME);
        } catch (Throwable $e) {
            logs()->error('Role change listener failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
