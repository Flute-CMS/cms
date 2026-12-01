<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\InvoiceRef;

/** Optional: the gateway can report the current state of a payment on request. */
interface PollsStatus
{
    public function poll(InvoiceRef $invoice, GatewayContext $ctx): ?GatewayEvent;
}
