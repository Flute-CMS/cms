<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

enum GatewayEventType: string
{
    case Paid = 'paid';
    case Failed = 'failed';
    case Pending = 'pending';
    case Refund = 'refund';
    case DisputeOpened = 'dispute_opened';
    case DisputeWon = 'dispute_won';
    case DisputeLost = 'dispute_lost';
}
