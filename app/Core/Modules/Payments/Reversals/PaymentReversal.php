<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Reversals;

use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use InvalidArgumentException;

/**
 * A verified refund or dispute event for a paid invoice, as a gateway driver reports
 * it. Built by {@see \Flute\Core\Modules\Payments\Contracts\HandlesPaymentReversals}
 * or by code that polls the PSP, applied with `payments()->processor()->applyReversal()`.
 */
final class PaymentReversal
{
    /**
     * @param string $transactionId  our invoice transaction id (`PaymentInvoice.transactionId`)
     * @param string $gatewayEventId the PSP's own id of this event — the dedupe key per invoice
     * @param ?int $amountMinor      refund amount in units of 10^-$places of $currency; null = everything
     *                               not refunded yet. Ignored for disputes (they always take what is left)
     * @param ?string $currency      ISO code of $amountMinor; must match the invoice currency when both are known
     * @param array<string, mixed> $raw the PSP payload, for the driver's own use; core never logs or stores it
     *                               (the notification itself is kept only masked, in the notification journal)
     * @param bool $cumulative       $amountMinor is the running total of all refunds of the invoice;
     *                               the refund service applies only what is not refunded yet
     * @param ?int $places           decimals of $amountMinor: null = ×100; the currency's own (`Money::places`) lets
     *                               a gateway `Money::minor` through as it is, a third decimal (KWD) included
     */
    public function __construct(
        public readonly PaymentReversalType $type,
        public readonly string $transactionId,
        public readonly string $gatewayEventId,
        public readonly ?int $amountMinor = null,
        public readonly ?string $currency = null,
        public readonly string $reason = '',
        public readonly array $raw = [],
        public readonly bool $cumulative = false,
        public readonly ?int $places = null,
    ) {
        if (trim($transactionId) === '') {
            throw new InvalidArgumentException('transactionId is required');
        }
        if (trim($gatewayEventId) === '' || strlen($gatewayEventId) > 191) {
            throw new InvalidArgumentException('gatewayEventId must be 1..191 characters');
        }
        if ($cumulative && $amountMinor === null) {
            throw new InvalidArgumentException('A cumulative refund needs the running total');
        }
        if ($places !== null && ( $places < 0 || $places > 4 )) {
            throw new InvalidArgumentException('places must be 0..4');
        }
        if ($amountMinor !== null && $amountMinor <= 0) {
            throw new InvalidArgumentException('amountMinor must be positive (or null for the full amount)');
        }
    }
}
