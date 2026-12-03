<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Symfony\Contracts\EventDispatcher\Event;

/** Fired after a cosmetic purchase is committed (balance debited, ownership row written). */
final class CosmeticPurchasedEvent extends Event
{
    public const NAME = 'flute.cosmetic.purchased';

    public function __construct(
        public readonly User $user,
        public readonly UserCosmetic $ownership,
        public readonly string $itemName,
    ) {
    }
}
