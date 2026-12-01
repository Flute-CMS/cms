<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A purchase was paid from the balance and delivered. Dispatched after the commit and
 * again from the outbox if the process died in between — a listener dedupes by
 * `purchaseId`.
 */
final class PurchaseCompletedEvent extends Event
{
    public const NAME = 'purchase.completed';

    /**
     * @param float $amount charged, balance units
     * @param string $source the seller (module id), first half of the purchase key
     * @param string $reference the seller's order id, second half of the purchase key
     * @param int $purchaseId `balance_purchases.id`
     * @param int $ledgerId `balance_histories.id` of the debit
     */
    public function __construct(
        public readonly User $user,
        public readonly float $amount,
        public readonly string $source,
        public readonly string $reference,
        public readonly int $purchaseId,
        public readonly int $ledgerId,
    ) {
    }
}
