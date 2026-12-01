<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A promo code's minimum is one number in the site currency, whatever the player pays in. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PromoMinimumInSiteCurrencyTest extends IntegrationTestCase
{
    private const CODE = 'PHPUNITMIN';
    private const CURRENCY = 'XTS';

    public function test_the_threshold_is_compared_with_what_reaches_the_balance(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->cleanup();

        $currency = new Currency();
        $currency->code = self::CURRENCY;
        $currency->minimum_value = 1;
        $currency->exchange_rate = 90;
        $currency->saveOrFail();

        $promo = new PromoCode();
        $promo->code = self::CODE;
        $promo->type = 'amount';
        $promo->value = 50;
        $promo->minimum_amount = 500;
        $promo->max_uses_per_user = 5;
        $promo->saveOrFail();

        try {
            $check = static fn(float $paid, string $in): array => ( new PaymentPromo() )->validate(
                self::CODE,
                1,
                $paid,
                currency: $in,
            );

            self::assertSame('amount', $check(6, self::CURRENCY)['type'], '6 × 90 = 540 on the balance');
            self::assertSame('amount', $check(500, '')['type'], 'no currency: the amount is already site money');

            try {
                $check(5, self::CURRENCY);
                self::fail('5 × 90 = 450 is under the threshold');
            } catch (PaymentPromoException $e) {
                self::assertStringContainsString(
                    '5.56',
                    $e->getMessage(),
                    'the player is told what to pay, in their currency',
                );
                self::assertStringContainsString(self::CURRENCY, $e->getMessage());
            }
        } finally {
            $this->cleanup();
        }
    }

    private function cleanup(): void
    {
        db()->delete('promo_codes', ['code' => self::CODE])->run();
        db()->delete('currencies', ['code' => self::CURRENCY])->run();
    }
}
