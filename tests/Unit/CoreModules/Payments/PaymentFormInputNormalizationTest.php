<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $replace === [] ? $key : $key . ' ' . implode(' ', $replace);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Core\Database\Entities\PromoCode;
    use Flute\Core\Modules\Payments\Controllers\PaymentFormController;
    use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
    use Flute\Core\Modules\Payments\Services\PaymentPromo;
    use Flute\Tests\Support\FluteTestCase;

    final class PaymentFormInputNormalizationTest extends FluteTestCase
    {
        public function test_validate_promo_normalization_rejects_array_payloads_before_float_cast(): void
        {
            $controller = new class extends PaymentFormController {
                public function code(mixed $code): ?string
                {
                    return $this->normalizePromoCode($code);
                }

                public function amount(mixed $amount): int|float|string|null
                {
                    return $this->normalizePaymentAmount($amount);
                }

                public function validationAmount(mixed $amount): float
                {
                    return $this->normalizePaymentAmountForValidation($amount);
                }
            };

            self::assertNull($controller->code(['SUMMER']));
            self::assertNull($controller->amount(['100']));
            self::assertSame('12.50', $controller->amount(" 12,50\u{00A0}"));
            self::assertSame(0.0, $controller->validationAmount('not numeric'));
            self::assertSame(12.5, $controller->validationAmount(' 12,5 '));
        }

        public function test_promo_code_zero_is_not_treated_as_empty(): void
        {
            $promo = new class extends PaymentPromo {
                public ?string $requestedCode = null;

                public function get(string $code): ?PromoCode
                {
                    $this->requestedCode = $code;

                    return null;
                }
            };

            try {
                $promo->validate(' 0 ', 1, 100);
                self::fail('Missing promo should throw.');
            } catch (PaymentPromoException $exception) {
                self::assertSame('lk.promo_not_found', $exception->getMessage());
                self::assertSame('0', $promo->requestedCode);
            }
        }

        public function test_promo_minimum_message_names_the_payment_currency(): void
        {
            // The minimum is site money; the message says what to pay, in the currency the player pays in.
            $code = ( new \ReflectionClass(PromoCode::class) )->newInstanceWithoutConstructor();
            $code->expires_at = null;
            $code->minimum_amount = 500.0;

            $promo = new class($code) extends PaymentPromo {
                public function __construct(
                    private readonly PromoCode $code,
                ) {
                }

                public function get(string $code): ?PromoCode
                {
                    return $this->code;
                }

                protected function rate(string $currency): float
                {
                    return 2.0;
                }
            };

            try {
                $promo->validate('BONUS', 1, 100.0, currency: 'RUB');
                self::fail('A top-up below the promo minimum must be rejected.');
            } catch (PaymentPromoException $exception) {
                self::assertSame('lk.promo_minimum_amount 250 RUB', $exception->getMessage());
            }
        }
    }
}
