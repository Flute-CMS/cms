<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

final class PurchaseResult
{
    /**
     * @param int $purchaseId `balance_purchases.id`, the same on every repeat of one key
     * @param float $amount what the purchase charged, balance units
     * @param int $ledgerId `balance_histories.id` of the debit
     * @param bool $replayed this call changed nothing: the key was already applied
     * @param bool $refunded all the money of this purchase has been returned
     * @param mixed $delivered what `$deliver` (or the refund's `$within`) returned; null on a repeat
     * @param float $refundedAmount returned so far, balance units
     */
    public function __construct(
        public readonly int $purchaseId,
        public readonly float $amount,
        public readonly int $ledgerId,
        public readonly bool $replayed = false,
        public readonly bool $refunded = false,
        public readonly mixed $delivered = null,
        public readonly float $refundedAmount = 0.0,
    ) {
    }
}
