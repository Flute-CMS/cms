<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

final class PaymentUrls
{
    public function __construct(
        private readonly string $gatewayId,
    ) {
    }

    public function webhook(): string
    {
        return self::webhookFor($this->gatewayId);
    }

    public function success(string $transactionId): string
    {
        return url('/lk/success', ['invoice' => $transactionId])->get();
    }

    public function fail(string $transactionId): string
    {
        return url('/lk/fail', ['invoice' => $transactionId])->get();
    }

    /** A page to top up from: under a modal-only top-up GET /lk answers 404. */
    public static function topUp(): string
    {
        return url(config('lk.only_modal') ? '/' : '/lk')->get();
    }

    /**
     * @param bool $legacy the address already saved in provider dashboards of installed
     *                     sites; both addresses stay routed
     */
    public static function webhookFor(string $gatewayId, bool $legacy = false): string
    {
        return url($legacy ? '/api/lk/handle/' . $gatewayId : '/api/payments/' . $gatewayId . '/webhook')->get();
    }
}
