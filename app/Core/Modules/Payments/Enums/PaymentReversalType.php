<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Enums;

/** What a gateway reports about money that already reached a paid invoice. */
enum PaymentReversalType: string
{
    /** Merchant-initiated return of the whole or part of the payment. */
    case Refund = 'refund';

    /** The payer's bank opened a dispute; the outcome is not known yet. */
    case DisputeOpened = 'dispute_opened';

    /** The dispute was closed in the merchant's favour. */
    case DisputeWon = 'dispute_won';

    /** The dispute was lost: a final chargeback. */
    case DisputeLost = 'dispute_lost';
}
