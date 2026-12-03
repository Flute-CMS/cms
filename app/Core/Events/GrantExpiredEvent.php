<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Database\Entities\UserRole;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A time-limited grant (role or cosmetic) lapsed and was removed by the `core.grants`
 * scheduled task. `$grant` is the already-deleted row, for its ids and kind.
 */
final class GrantExpiredEvent extends Event
{
    public const NAME = 'flute.grant.expired';

    public function __construct(
        public readonly User $user,
        public readonly UserRole|UserCosmetic $grant,
        public readonly string $label,
        public readonly DateTimeImmutable $expiresAt,
    ) {
    }
}
