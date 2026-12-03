<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Money of a balance purchase went back to its buyer, all or part; the seller takes the goods back.
 * Dispatched after the commit and again from the outbox; a listener dedupes by `ledgerId`.
 */
final class PurchaseRefundedEvent extends Event
{
    public const NAME = 'purchase.refunded';

    /**
     * @param float $amount returned, balance units
     * @param string $source the seller (module id), first half of the purchase key
     * @param string $reference the seller's order id, second half of the purchase key
     * @param int $purchaseId `balance_purchases.id`
     * @param int $ledgerId `balance_histories.id` of this refund
     * @param bool $full nothing of the purchase is left to return
     */
    public function __construct(
        public readonly User $user,
        public readonly float $amount,
        public readonly string $source,
        public readonly string $reference,
        public readonly int $purchaseId,
        public readonly int $ledgerId,
        public readonly bool $full = true,
    ) {
    }
}
