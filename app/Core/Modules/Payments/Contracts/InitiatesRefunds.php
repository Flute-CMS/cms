<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\InvoiceRef;
use Flute\Core\Modules\Payments\Gateway\Money;

/** Optional: a refund started from the site calls the gateway API. */
interface InitiatesRefunds
{
    /** @throws GatewayException the gateway refused */
    public function refund(InvoiceRef $invoice, Money $amount, string $reason, GatewayContext $ctx): GatewayEvent;
}
