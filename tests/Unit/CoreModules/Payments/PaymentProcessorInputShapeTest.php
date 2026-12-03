<?php

declare(strict_types = 1);

/** Payment money path: amount and transaction-id resolution, and AmountVerifier's fail-closed check. Helpers are stubbed per namespace. */

namespace Flute\Core\Modules\Payments\Processors {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class() {
                public function warning(string $message, array $context = []): void
                {
                }

                public function info(string $message, array $context = []): void
                {
                }

                public function error(string $message, array $context = []): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Core\Database\Entities\PaymentGateway;
    use Flute\Core\Database\Entities\PaymentInvoice;
    use Flute\Core\Modules\Payments\Exceptions\PaymentException;
    use Flute\Core\Modules\Payments\Factories\GatewayFactory;
    use Flute\Core\Modules\Payments\Processors\AmountVerifier;
    use Flute\Core\Modules\Payments\Processors\GatewayCompletionResolver;
    use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\CoreModules\Payments\Fixtures\NullGatewayFactory;
    use stdClass;
    use Symfony\Component\EventDispatcher\EventDispatcher;

    final class PaymentProcessorInputShapeTest extends FluteTestCase
    {
        public function test_calculate_promo_bonus_accepts_valid_shapes(): void
        {
            $processor = $this->processor();

            self::assertSame(25.0, $processor->calculatePromoBonus(['type' => 'percentage', 'value' => 25], 100));
            self::assertSame(15.5, $processor->calculatePromoBonus(['type' => 'amount', 'value' => '15.5'], 100));
        }

        public function test_calculate_promo_bonus_ignores_malformed_shapes(): void
        {
            $processor = $this->processor();

            self::assertSame(0.0, $processor->calculatePromoBonus([], 100));
            self::assertSame(0.0, $processor->calculatePromoBonus(['type' => 'percentage', 'value' => 150], 100));
            self::assertSame(0.0, $processor->calculatePromoBonus(['type' => 'percentage', 'value' => -5], 100));
            self::assertSame(0.0, $processor->calculatePromoBonus(['type' => 'amount', 'value' => 'free'], 100));
            self::assertSame(0.0, $processor->calculatePromoBonus(['type' => 'amount', 'value' => 10], 0));
        }

        public function test_gateway_amount_resolution_accepts_only_scalar_numeric_values(): void
        {
            self::assertSame(12.5, $this->resolveAmountFromGatewayData(['sum' => '12,50']));
            self::assertSame(9.99, $this->resolveAmountFromGatewayData(['paymentAmount' => 9.99]));
            self::assertNull($this->resolveAmountFromGatewayData(['amount' => ['10']]));
            self::assertNull($this->resolveAmountFromGatewayData(['sum' => new stdClass()]));
            self::assertNull($this->resolveAmountFromGatewayData(['amount' => 'USD 12.50']));
        }

        public function test_transaction_id_candidates_are_explicit_and_not_extracted_from_arbitrary_payload(): void
        {
            self::assertSame(
                ['invoice-123', 'response-456'],
                $this->collectTransactionIdCandidates([
                    'note' => 'paid invoice 999999999999',
                    'nested' => ['transactionId' => 'nested-should-not-count'],
                    'transactionId' => 'invoice-123',
                ], [
                    'invoice_id' => 'response-456',
                    'random' => 'invoice-123',
                ]),
            );
        }

        public function test_process_payment_rejects_uninitialized_gateway_before_purchase_call(): void
        {
            $invoice = new PaymentInvoice();
            $invoice->amount = 100.0;
            $invoice->originalAmount = 100.0;
            $invoice->transactionId = '123456789012';
            $invoice->currency = null;

            $gatewayEntity = new PaymentGateway();
            $gatewayEntity->adapter = 'BrokenGateway';
            $gatewayEntity->fee = 0.0;
            $gatewayEntity->additional = '[]';

            $processor = new PaymentProcessor(new NullGatewayFactory(), new EventDispatcher());

            $this->expectException(PaymentException::class);
            $this->expectExceptionMessage('Gateway could not be initialized');

            $processor->processPayment($invoice, $gatewayEntity);
        }

        public function test_amount_verifier_passes_within_tolerance_and_credits_fee_inclusive(): void
        {
            $this->verifyAmount(100.0, 0.0, 100.0, 'tx-ok');

            // Within the default 1% tolerance.
            $this->verifyAmount(100.0, 0.0, 99.5, 'tx-tol');

            // Fee-inclusive: 100 + 10% = 110.
            $this->verifyAmount(100.0, 10.0, 110.0, 'tx-fee');

            // Reaching this point without exception is the assertion.
            self::assertTrue(true);
        }

        public function test_amount_verifier_rejects_already_below_minimum_allowed(): void
        {
            $this->expectException(PaymentException::class);
            $this->expectExceptionMessage('Amount too low');

            // Expected 100 with ~1 tolerance: the floor is ~99, 90 is below.
            $this->verifyAmount(100.0, 0.0, 90.0, 'tx-low');
        }

        public function test_amount_verifier_fails_closed_on_non_positive_expected_amount(): void
        {
            $this->expectException(PaymentException::class);
            $this->expectExceptionMessage('non-positive expected amount');

            // H7 fail-closed: corrupted/tampered invoice must never auto-credit.
            $this->verifyAmount(0.0, 0.0, 5.0, 'tx-zero');
        }

        public function test_amount_verifier_rejects_null_gateway_amount(): void
        {
            $this->expectException(PaymentException::class);
            $this->expectExceptionMessage('gateway did not return amount');

            $this->verifyAmount(100.0, 0.0, null, 'tx-null');
        }

        private function processor(): PaymentProcessor
        {
            return new PaymentProcessor(new GatewayFactory(), new EventDispatcher());
        }

        private function resolveAmountFromGatewayData(array $data): ?float
        {
            return ( new GatewayCompletionResolver() )->resolveAmountFromGatewayData($data);
        }

        private function collectTransactionIdCandidates(array ...$sources): array
        {
            return ( new GatewayCompletionResolver() )->collectTransactionIdCandidates(...$sources);
        }

        private function verifyAmount(
            float $expectedBase,
            float $fee,
            ?float $verifyAmount,
            string $transactionId,
        ): void {
            ( new AmountVerifier() )->verify($expectedBase, $fee, $verifyAmount, $transactionId);
        }
    }
}
