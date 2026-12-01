<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Database\Entities\UserRole;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A time-limited grant (role or cosmetic) lapses within {@see \Flute\Core\Services\GrantService::WARN_BEFORE}.
 * Fired once per grant period by the `core.grants` scheduled task; renewing re-arms it.
 */
final class GrantExpiringEvent extends Event
{
    public const NAME = 'flute.grant.expiring';

    public function __construct(
        public readonly User $user,
        public readonly UserRole|UserCosmetic $grant,
        public readonly string $label,
        public readonly DateTimeImmutable $expiresAt,
    ) {
    }
}
