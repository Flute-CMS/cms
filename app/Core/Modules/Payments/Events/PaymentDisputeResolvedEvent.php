<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A dispute ended, won or lost (the final chargeback).
 * Dispatched after the commit and again from the outbox — a listener dedupes by `reversalId`.
 */
final class PaymentDisputeResolvedEvent extends Event
{
    public const NAME = 'payment.dispute_resolved';

    /** @param int $reversalId `payment_reversals.id` */
    public function __construct(
        public readonly PaymentInvoice $invoice,
        public readonly User $user,
        public readonly bool $won,
        public readonly int $reversalId,
    ) {
    }
}
