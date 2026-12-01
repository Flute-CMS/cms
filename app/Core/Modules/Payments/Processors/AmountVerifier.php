<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Services\Minor;
use InvalidArgumentException;

/**
 * Amount-verification policy: fail-closed, throws PaymentException when the gateway amount does not match the invoice.
 * The caller rolls back its open DB transaction on failure; this class performs no DB work.
 */
class AmountVerifier
{
    /**
     * Amounts are compared as integers in the minor unit of the gateway currency.
     *
     * @param float      $expectedBaseAmount Base amount before gateway fee (originalAmount when currency-converted, otherwise amount).
     * @param float      $gatewayFee         Gateway fee percent (0 when none).
     * @param float|null $verifyAmount       Amount reported by the gateway, or null when none was returned.
     * @param string     $transactionId      Invoice transaction id (used in log/exception messages).
     * @param int        $places             Decimals of the currency both amounts are in.
     *
     * @throws PaymentException When verification fails.
     */
    public function verify(
        float $expectedBaseAmount,
        float $gatewayFee,
        ?float $verifyAmount,
        string $transactionId,
        int $places = Minor::PLACES,
    ): void {
        // Gateway receives fee-inclusive amount, so adjust expected for verification
        $expected = GatewayPaymentDataBuilder::withFee($expectedBaseAmount, $gatewayFee, $places);

        // createInvoice() keeps amounts positive, so a non-positive expected amount means a tampered invoice: never auto-credit it.
        if ($expected <= 0) {
            throw new PaymentException(
                "Amount verification failed: invoice {$transactionId} has non-positive expected amount and cannot be credited automatically",
            );
        }

        $expectedAmount = Minor::decimal($expected, $places);

        if ($verifyAmount === null) {
            logs()->warning(
                "Payment amount verification failed (null) for transaction {$transactionId}, expected {$expectedAmount}",
            );

            throw new PaymentException(
                "Amount verification failed: gateway did not return amount for transaction {$transactionId}",
            );
        }

        try {
            $received = Minor::of($verifyAmount, $places);
        } catch (InvalidArgumentException) {
            throw new PaymentException(
                "Amount verification failed: gateway returned no usable amount for transaction {$transactionId}",
            );
        }

        // Rounded down: the window is never wider than the configured percent. The floor
        // of one hundredth of the major unit is the allowance for the gateway's own rounding.
        $tolerancePercent = Minor::of(min((float) config('lk.amount_tolerance_percent', 1), 5));
        $tolerance = max(intdiv(10 ** $places, 100), intdiv($expected * $tolerancePercent, 10_000));
        $minAllowed = max(0, $expected - $tolerance);

        if ($received < $minAllowed) {
            throw new PaymentException(
                'Amount too low: expected at least ' . Minor::decimal($minAllowed, $places) . ', received '
                    . Minor::decimal($received, $places),
            );
        }

        if (abs($received - $expected) > $tolerance) {
            logs()->info('payments.amount.difference', [
                'transaction_id' => $transactionId,
                'expected' => $expectedAmount,
                'received' => Minor::decimal($received, $places),
            ]);
        }
    }

    /**
     * An open-amount invoice (the sum is known only after the payment): whatever the gateway
     * reports is the payment, held to the site's limits instead of to the invoice.
     *
     * @param float  $minimum smallest base amount the site accepts (payer currency, major units)
     * @param float  $maximum largest one
     *
     * @throws PaymentException no usable amount, or the base is outside the limits
     *
     * @return string the base amount (fee taken out), decimal in the currency's places
     */
    public function verifyOpen(
        ?float $verifyAmount,
        float $gatewayFee,
        float $minimum,
        float $maximum,
        string $transactionId,
        int $places = Minor::PLACES,
    ): string {
        try {
            $received = $verifyAmount !== null ? Minor::of($verifyAmount, $places) : 0;
        } catch (InvalidArgumentException) {
            $received = 0;
        }

        if ($received <= 0) {
            throw new PaymentException("Amount verification failed: no usable amount for transaction {$transactionId}");
        }

        // The gateway took base + fee: the fee comes out of what it reports.
        $base = $gatewayFee > 0 ? Minor::share($received, 10_000, 10_000 + Minor::of($gatewayFee)) : $received;

        if ($base < Minor::of($minimum, $places) || $base > Minor::of($maximum, $places)) {
            logs()->warning('payments.open_amount.out_of_limits', [
                'transaction_id' => $transactionId,
                'received' => Minor::decimal($received, $places),
            ]);

            throw new PaymentException(
                'Amount outside the site limits: received ' . Minor::decimal($received, $places),
            );
        }

        return Minor::decimal($base, $places);
    }
}
