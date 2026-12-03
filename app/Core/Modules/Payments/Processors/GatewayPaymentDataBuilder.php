<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Services\Minor;

/**
 * Pure builder for the Omnipay purchase() payload: fee-inclusive amount, placeholder substitution and flattening of the "keys" map.
 */
class GatewayPaymentDataBuilder
{
    /**
     * The fee-inclusive amount a legacy driver is handed: balance-scale, two decimals.
     *
     * @param float|int|string $baseAmount Amount before fee (originalAmount when currency-converted, otherwise amount).
     * @param float|int|string $feePercent Gateway fee percent (<= 0 means no fee).
     */
    public function computeGatewayAmount(float|int|string $baseAmount, float|int|string $feePercent): float
    {
        return Minor::major(self::withFee($baseAmount, $feePercent));
    }

    /** The same amount as the gateway's own money: the fee is rounded in the currency's minor unit. */
    public function gatewayMoney(float|int|string $baseAmount, float|int|string $feePercent, string $currency): Money
    {
        return Money::ofMinor(self::withFee($baseAmount, $feePercent, Money::places($currency)), $currency);
    }

    /**
     * Base plus fee, in minor units of a unit with $places decimals. What is sent to the
     * gateway and what its notification is compared with are this one number.
     */
    public static function withFee(
        float|int|string $baseAmount,
        float|int|string $feePercent,
        int $places = Minor::PLACES,
    ): int {
        $base = Minor::of($baseAmount, $places);

        return $feePercent > 0 ? $base + Minor::percent($base, $feePercent) : $base;
    }

    /**
     * Substitute {{amount}} / {{transactionId}} / {{currency}} placeholders in every
     * string value of the gateway "additional" config; non-string values pass through untouched.
     *
     * @param array  $additional    Decoded gateway additional config.
     * @param float|int|string $gatewayAmount Fee-inclusive amount.
     * @param string $transactionId Invoice transaction id.
     * @param string $currencyCode  Currency code (empty string when none).
     *
     * @return array Additional config with placeholders replaced.
     */
    public function applyPlaceholders(
        array $additional,
        float|int|string $gatewayAmount,
        string $transactionId,
        string $currencyCode,
    ): array {
        foreach ($additional as $key => $val) {
            if (!is_string($val)) {
                continue;
            }

            $additional[$key] = str_replace(
                ['{{amount}}', '{{transactionId}}', '{{currency}}'],
                [(string) $gatewayAmount, $transactionId, $currencyCode],
                $val,
            );
        }

        return $additional;
    }

    /**
     * Flatten a nested "keys" map into the top-level payment data, dropping the "keys"
     * entry afterwards. No-op when "keys" is absent or not an array.
     *
     * @param array $paymentData Payment data possibly containing a "keys" sub-array.
     *
     * @return array Payment data with "keys" flattened and removed.
     */
    public function flattenKeys(array $paymentData): array
    {
        if (isset($paymentData['keys']) && is_array($paymentData['keys'])) {
            foreach ($paymentData['keys'] as $key => $value) {
                $paymentData[$key] = $value;
            }

            unset($paymentData['keys']);
        }

        return $paymentData;
    }
}
