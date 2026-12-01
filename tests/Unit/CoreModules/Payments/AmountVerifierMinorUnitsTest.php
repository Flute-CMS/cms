<?php

declare(strict_types = 1);

/** Amounts compare as integers in the gateway currency's minor unit. Helpers are stubbed per namespace. */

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
    use Flute\Core\Modules\Payments\Exceptions\PaymentException;
    use Flute\Core\Modules\Payments\Processors\AmountVerifier;
    use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;

    final class AmountVerifierMinorUnitsTest extends FluteTestCase
    {
        /** @return iterable<string, array{float, float, float, int, bool}> expected base, fee %, received, places, accepted */
        public static function boundaries(): iterable
        {
            // tolerance is 1 %, rounded down, and never less than 0.01 of the major unit
            yield 'float noise in the expected amount, one cent short' => [0.1 + 0.2, 0.0, 0.29, 2, true];
            yield 'float noise in the expected amount, two cents short' => [0.1 + 0.2, 0.0, 0.28, 2, false];
            yield 'exact amount with a fee that does not round evenly' => [19.99, 2.9, 20.57, 2, true];
            yield 'last cent inside the window' => [19.99, 2.9, 20.37, 2, true];
            yield 'first cent outside the window' => [19.99, 2.9, 20.36, 2, false];
            yield 'received with float noise at the edge' => [100.0, 0.0, 98.99999999999999, 2, true];
            yield 'received just under the edge' => [100.0, 0.0, 98.99, 2, false];
            yield 'overpayment' => [100.0, 0.0, 250.0, 2, true];
            yield 'three decimals, exact' => [10.5, 2.9, 10.805, 3, true];
            yield 'three decimals, last unit inside' => [10.5, 2.9, 10.697, 3, true];
            yield 'three decimals, first unit outside' => [10.5, 2.9, 10.696, 3, false];
            yield 'no decimals, exact' => [1000.0, 2.9, 1029.0, 0, true];
            yield 'no decimals, inside' => [1000.0, 2.9, 1019.0, 0, true];
            yield 'no decimals, outside' => [1000.0, 2.9, 1018.0, 0, false];
            yield 'negative amount from the gateway' => [100.0, 0.0, -100.0, 2, false];
        }

        #[DataProvider('boundaries')]
        public function test_the_window_is_exact_to_the_minor_unit(
            float $base,
            float $fee,
            float $received,
            int $places,
            bool $accepted,
        ): void {
            try {
                ( new AmountVerifier() )->verify($base, $fee, $received, 'tx', $places);
                self::assertTrue($accepted, 'a short payment passed');
            } catch (PaymentException $e) {
                self::assertFalse($accepted, $e->getMessage());
            }
        }

        public function test_a_number_that_is_not_an_amount_is_a_refusal_not_an_error(): void
        {
            $this->expectException(PaymentException::class);

            ( new AmountVerifier() )->verify(100.0, 0.0, NAN, 'tx');
        }

        public function test_what_is_charged_is_what_the_notification_is_compared_with(): void
        {
            $builder = new GatewayPaymentDataBuilder();

            foreach ([[19.99, 2.9, 'RUB'], [10.5, 2.9, 'KWD'], [1000, 2.9, 'JPY'], [0.1 + 0.2, 3.5, 'USD']] as [
                $base,
                $fee,
                $currency,
            ]) {
                $money = $builder->gatewayMoney($base, $fee, $currency);
                $places = strlen(explode('.', $money->decimal() . '.')[1]);

                ( new AmountVerifier() )->verify((float) $base, $fee, (float) $money->decimal(), 'tx', $places);
                self::assertSame(GatewayPaymentDataBuilder::withFee($base, $fee, $places), $money->minor);
            }
        }

        public function test_the_fee_is_rounded_in_the_minor_unit_of_the_currency(): void
        {
            $builder = new GatewayPaymentDataBuilder();

            self::assertSame('20.57', $builder->gatewayMoney(19.99, 2.9, 'RUB')->decimal());
            self::assertSame('10.805', $builder->gatewayMoney(10.5, 2.9, 'KWD')->decimal()); // 10.8045
            self::assertSame('1029', $builder->gatewayMoney(1000, 2.9, 'JPY')->decimal());
            self::assertSame('0.31', $builder->gatewayMoney(0.1 + 0.2, 3.5, 'USD')->decimal()); // 0.3105
            self::assertSame('100.00', $builder->gatewayMoney('100.00', 0, 'EUR')->decimal());
            self::assertSame(20.57, $builder->computeGatewayAmount(19.99, 2.9));
            self::assertSame(0.3, $builder->computeGatewayAmount(0.1 + 0.2, 0));
        }
    }
}
