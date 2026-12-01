<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A refund of a paid invoice was applied. Dispatched after the commit and again from
 * the outbox if the process died in between — a listener dedupes by `reversalId`.
 */
final class PaymentRefundedEvent extends Event
{
    public const NAME = 'payment.refunded';

    /**
     * @param float $balanceDebited taken from the balance by this refund, balance units (0 when nothing was left)
     * @param bool $full the invoice is refunded in full after this refund
     * @param int $reversalId `payment_reversals.id`
     */
    public function __construct(
        public readonly PaymentInvoice $invoice,
        public readonly User $user,
        public readonly float $balanceDebited,
        public readonly bool $full,
        public readonly int $reversalId,
    ) {
    }
}
