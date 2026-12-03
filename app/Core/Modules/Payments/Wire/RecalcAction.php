<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Receipt recompute from {@see PaymentAmountResolver}; every monetary figure comes from the database, never from the request.
 * Read-only: creates no invoice and mutates nothing, so it carries no throttle.
 */
final class RecalcAction
{
    public function __construct(
        private readonly PaymentAmountResolver $resolver,
    ) {
    }

    public function __invoke(PageContext $context): ActionResult
    {
        $currency = is_string($context->input('currency')) ? (string) $context->input('currency') : '';
        $gateway = is_string($context->input('gateway')) && $context->input('gateway') !== ''
            ? (string) $context->input('gateway')
            : null;
        $rawAmount = PaymentAmountResolver::normalizeAmount($context->input('amount'));
        $amount = is_numeric($rawAmount) ? (float) $rawAmount : 0.0;

        if ($amount <= 0 || !$this->resolver->hasCurrency($currency)) {
            return ActionResult::make()->event('flute:lk.receipt', [
                'amountToPay' => null,
                'amountToReceive' => null,
            ]);
        }

        $method = is_string($context->input('method')) && $context->input('method') !== ''
            ? (string) $context->input('method')
            : null;
        $receipt = $this->resolver->receipt($currency, $gateway, $amount, method: $method);
        $receipt['minimum'] = $this->resolver->effectiveMinimum($currency, $gateway);

        return ActionResult::make()->event('flute:lk.receipt', $receipt);
    }
}
