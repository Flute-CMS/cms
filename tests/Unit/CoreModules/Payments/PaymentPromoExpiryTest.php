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
    use DateTimeImmutable;
    use Flute\Core\Database\Entities\PromoCode;
    use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
    use Flute\Core\Modules\Payments\Services\PaymentPromo;
    use Flute\Tests\Support\FluteTestCase;

    /** A code is dead from its expiry second on; until then the next check (here: the minimum) decides. */
    final class PaymentPromoExpiryTest extends FluteTestCase
    {
        private const EXPIRES = '2026-05-01 12:00:00';

        public function test_a_code_expires_at_its_expiry_second(): void
        {
            self::assertSame('lk.promo_expired', $this->refusal(self::EXPIRES, '2026-05-01 12:00:00'));
            self::assertSame('lk.promo_expired', $this->refusal(self::EXPIRES, '2026-05-01 12:00:01'));
        }

        public function test_a_code_is_alive_one_second_before_its_expiry_or_without_one(): void
        {
            self::assertStringStartsWith('lk.promo_minimum_amount', $this->refusal(
                self::EXPIRES,
                '2026-05-01 11:59:59',
            ));
            self::assertStringStartsWith('lk.promo_minimum_amount', $this->refusal(null, '2026-05-01 12:00:00'));
        }

        private function refusal(?string $expires, string $now): string
        {
            $code = ( new \ReflectionClass(PromoCode::class) )->newInstanceWithoutConstructor();
            $code->expires_at = $expires === null ? null : new DateTimeImmutable($expires);
            $code->minimum_amount = 500.0;

            $promo = new class($code, new DateTimeImmutable($now)) extends PaymentPromo {
                public function __construct(
                    private readonly PromoCode $code,
                    private readonly DateTimeImmutable $at,
                ) {
                }

                public function get(string $code): ?PromoCode
                {
                    return $this->code;
                }

                protected function now(): DateTimeImmutable
                {
                    return $this->at;
                }

                protected function rate(string $currency): float
                {
                    return 1.0;
                }
            };

            try {
                $promo->validate('BONUS', 1, 100.0, currency: 'RUB');
            } catch (PaymentPromoException $e) {
                return $e->getMessage();
            }

            self::fail('the code was accepted');
        }
    }
}
