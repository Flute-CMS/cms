<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Services\Minor;
use InvalidArgumentException;

/**
 * Server-side pricing facts. Amounts and the effective minimum are recomputed from the database; client-supplied amountToPay / amountToReceive are discarded.
 */
final class PaymentAmountResolver
{
    /** @var array<string, array{exchange_rate: float, minimum: float, gateways: array<string, array{fee: float, bonus: float, minimum: ?float, methods?: array<string, array{fee: float, bonus: float}>}>}>|null */
    private ?array $map;

    /**
     * @param array<string, array{exchange_rate: float, minimum: float, gateways: array<string, array{fee: float, bonus: float, minimum: ?float, methods?: array<string, array{fee: float, bonus: float}>}>}>|null $map
     *        Pre-built pricing map (used by tests to avoid a DB round-trip); when
     *        null, the map is loaded from the database in {@see build()}.
     */
    public function __construct(?array $map = null)
    {
        // Lazy: the constructor must not touch the DB or cache; it can run during provider boot, before they are ready.
        $this->map = $map;
    }

    /**
     * @return array<string, array{exchange_rate: float, minimum: float, gateways: array<string, array{fee: float, bonus: float, minimum: ?float, methods?: array<string, array{fee: float, bonus: float}>}>}>
     */
    private function map(): array
    {
        return $this->map ??= $this->build();
    }

    public function isValidPair(string $currency, string $gateway): bool
    {
        return isset($this->map()[$currency]['gateways'][$gateway]);
    }

    public function hasCurrency(string $currency): bool
    {
        return isset($this->map()[$currency]);
    }

    /**
     * Gateway minimum takes priority over the currency minimum.
     */
    public function effectiveMinimum(string $currency, ?string $gateway): float
    {
        if ($gateway !== null && isset($this->map()[$currency]['gateways'][$gateway])) {
            $min = $this->map()[$currency]['gateways'][$gateway]['minimum'];
            if ($min !== null) {
                return (float) $min;
            }
        }

        return (float) ( $this->map()[$currency]['minimum'] ?? 0 );
    }

    /**
     * What the invoice will hold in balance units, before any bonus: the amount the
     * credit takes a percentage promo from.
     */
    public function invoiceAmount(string $currency, float $amount): float
    {
        return $this->receipt($currency, null, $amount)['amountToReceive'];
    }

    /**
     * Recompute the receipt purely from server-trusted facts.
     *
     * @return array{amountToPay: float, amountToReceive: float, fee: float, feeAmount: float, bonus: float, bonusAmount: float}
     */
    public function receipt(
        string $currency,
        ?string $gateway,
        float $amount,
        float $promoBonus = 0.0,
        ?string $method = null,
    ): array {
        // The same integer arithmetic the invoice and the credit use, so the receipt
        // shows exactly what will be charged and credited.
        try {
            $pay = Minor::of($amount);
            $receive = Minor::convert($pay, $this->map()[$currency]['exchange_rate'] ?? 1);
            $promo = max(0, Minor::of($promoBonus));
        } catch (InvalidArgumentException) {
            [$pay, $receive, $promo] = [0, 0, 0];
        }

        $data = $gateway !== null ? $this->map()[$currency]['gateways'][$gateway] ?? [] : [];
        $data = $method !== null ? $data['methods'][$method] ?? $data : $data;
        $fee = (float) ( $data['fee'] ?? 0 );
        $bonus = (float) ( $data['bonus'] ?? 0 );
        $feeAmount = $fee > 0 ? Minor::percent($pay, $fee) : 0;
        $bonusAmount = $bonus > 0 ? Minor::percent($receive, $bonus) : 0;

        return [
            'amountToPay' => Minor::major($pay + $feeAmount),
            'amountToReceive' => Minor::major($receive + $bonusAmount + $promo),
            'fee' => $fee,
            'feeAmount' => Minor::major($feeAmount),
            'bonus' => $bonus,
            'bonusAmount' => Minor::major($bonusAmount),
        ];
    }

    /**
     * Normalizes a client amount (spaces, NBSP, comma decimals) to a numeric string; null for non-scalar payloads (array injection).
     */
    public static function normalizeAmount(mixed $amount): int|float|string|null
    {
        if (!is_scalar($amount)) {
            return null;
        }

        if (is_string($amount)) {
            $amount = str_replace([' ', "\u{00A0}"], '', $amount);
            $amount = str_replace(',', '.', $amount);
        }

        return match (true) {
            is_int($amount), is_float($amount), is_string($amount) => $amount,
            default => null,
        };
    }

    /**
     * @return array<string, array{exchange_rate: float, minimum: float, gateways: array<string, array{fee: float, bonus: float, minimum: ?float, methods?: array<string, array{fee: float, bonus: float}>}>}>
     */
    private function build(): array
    {
        $map = [];

        $currencies = cache()->callback('flute.currencies', static fn() => Currency::findAll(), 3600);

        foreach ($currencies as $currency) {
            $code = $currency->code;
            $gateways = [];

            foreach ($currency->paymentGateways as $gateway) {
                if ($gateway->enabled === false) {
                    continue;
                }

                $methods = [];
                foreach ($gateway->methods ?? [] as $entry) {
                    if (is_array($entry) && is_string($entry['id'] ?? null)) {
                        $methods[$entry['id']] = PaymentMethods::rates($gateway, $entry['id']);
                    }
                }

                $gateways[$gateway->adapter] = [
                    'fee' => (float) ( $gateway->fee ?? 0 ),
                    'bonus' => (float) ( $gateway->bonus ?? 0 ),
                    'minimum' => $gateway->minimumAmount !== null ? (float) $gateway->minimumAmount : null,
                    'methods' => $methods,
                ];
            }

            $map[$code] = [
                'exchange_rate' => (float) $currency->exchange_rate,
                'minimum' => (float) $currency->minimum_value,
                'gateways' => $gateways,
            ];
        }

        return $map;
    }
}
