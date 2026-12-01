<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Support\FluteRequest;
use Omnipay\Common\Message\ResponseInterface;

/**
 * Optional for a PSP that reports refunds and disputes: after the normal signature check a non-null reversal is applied, null is a payment.
 */
interface HandlesPaymentReversals
{
    /**
     * @param ResponseInterface $verified the gateway response built from this request
     *                                    (its signature has been checked). Read the
     *                                    event from it, never from unverified input.
     */
    public function parseReversal(FluteRequest $request, ResponseInterface $verified): ?PaymentReversal;
}
