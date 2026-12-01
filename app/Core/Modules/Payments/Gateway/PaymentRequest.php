<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

final class PaymentRequest
{
    /**
     * @param Money $amount fee-inclusive amount to pay, in the invoice currency
     * @param array<string, string> $payer values of the definition's payer fields, validated by core
     * @param ?string $method a declared {@see PaymentMethod} id the payer picked; null — the gateway's own choice
     * @param bool $widget answer with {@see Checkout::widget()}; false — the ordinary page (also the fallback)
     */
    public function __construct(
        public readonly string $transactionId,
        public readonly Money $amount,
        public readonly string $description,
        public readonly string $locale,
        public readonly ?string $payerEmail,
        public readonly string $payerIp,
        public readonly array $payer = [],
        public readonly bool $signedIn = true,
        public readonly ?string $method = null,
        public readonly bool $widget = false,
    ) {
    }
}
