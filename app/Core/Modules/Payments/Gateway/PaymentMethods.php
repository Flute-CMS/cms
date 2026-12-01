<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Throwable;

/**
 * The payment methods a gateway row offers: its driver's declared methods, narrowed and ordered by the owner's choice. The one place the
 * top-up window, the purchase and the checkout read them from.
 */
final class PaymentMethods
{
    /** @return list<PaymentMethod> */
    public static function enabled(PaymentGateway $gateway): array
    {
        return self::pick(self::declared($gateway->adapter), $gateway->methods ?? []);
    }

    /**
     * @param list<PaymentMethod> $declared
     * @param array<array-key, mixed> $ids saved entries in the owner's order: an id, or {id, fee?, bonus?}
     * @return list<PaymentMethod>
     */
    public static function pick(array $declared, array $ids): array
    {
        $byId = [];
        foreach ($declared as $method) {
            $byId[$method->id] = $method;
        }

        $out = [];
        foreach ($ids as $entry) {
            $id = self::idOf($entry);
            if ($id !== null && isset($byId[$id])) {
                $out[$id] = $byId[$id];
            }
        }

        return array_values($out);
    }

    /**
     * The method a payer may pay this invoice with: turned on, in this currency, within its limits.
     * Null when `$id` is null or empty; false when it is not allowed.
     */
    public static function allowed(
        PaymentGateway $gateway,
        ?string $id,
        string $currency,
        int|float|string $amount,
    ): PaymentMethod|false|null {
        if ($id === null || $id === '') {
            return null;
        }

        foreach (self::enabled($gateway) as $method) {
            if ($method->id === $id) {
                return $method->supportsCurrency($currency) && $method->admits($amount) ? $method : false;
            }
        }

        return false;
    }

    /**
     * Fee and bonus percent of a method: its own when the owner set one, else the gateway's.
     *
     * @return array{fee: float, bonus: float}
     */
    public static function rates(PaymentGateway $gateway, ?string $id): array
    {
        $rates = ['fee' => (float) $gateway->fee, 'bonus' => (float) $gateway->bonus];

        foreach ($id !== null ? $gateway->methods ?? [] : [] as $entry) {
            if (is_array($entry) && self::idOf($entry) === $id) {
                foreach (['fee', 'bonus'] as $key) {
                    if (is_numeric($entry[$key] ?? null)) {
                        $rates[$key] = (float) $entry[$key];
                    }
                }
            }
        }

        return $rates;
    }

    /** The fee percent the invoice was created with, else the gateway's (an invoice older than the stamp). */
    public static function invoiceFee(PaymentInvoice $invoice, ?PaymentGateway $gateway): float
    {
        return self::storedRate($invoice->getAdditional(), $gateway, 'fee');
    }

    public static function invoiceBonus(PaymentInvoice $invoice, ?PaymentGateway $gateway): float
    {
        return self::storedRate($invoice->getAdditional(), $gateway, 'bonus');
    }

    /**
     * What the invoice keeps of its rates: the fee always, so a later change of the gateway's fee moves neither
     * the checkout nor the refund ceiling of this invoice; the bonus only for a method.
     *
     * @return array<string, float>
     */
    public static function stamp(PaymentGateway $gateway, ?string $method): array
    {
        return $method !== null ? self::rates($gateway, $method) : ['fee' => self::rates($gateway, null)['fee']];
    }

    /** @param array<array-key, mixed> $additional an invoice's `additional` */
    public static function storedRate(array $additional, ?PaymentGateway $gateway, string $key): float
    {
        $stored = $additional[$key] ?? null;
        $rate = is_numeric($stored) ? (float) $stored : (float) ( $gateway->{$key} ?? 0 );

        return $rate > 0 ? $rate : 0.0;
    }

    private static function idOf(mixed $entry): ?string
    {
        $id = is_array($entry) ? $entry['id'] ?? null : $entry;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** @return list<PaymentMethod> */
    public static function declared(string $adapter): array
    {
        try {
            return payments()->gateways()->definition($adapter)->paymentMethods ?? [];
        } catch (Throwable) {
            // Two drivers claim the id (refused at start anyway), or no gateway registry at all.
            return [];
        }
    }
}
