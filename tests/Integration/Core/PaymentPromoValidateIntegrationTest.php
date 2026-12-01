<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentPromoValidateIntegrationTest extends IntegrationTestCase
{
    private const PREFIX = 'PHPUNITPV';
    private const CURRENCY = 'XTR';

    public function test_the_credit_lock_reads_the_named_code_not_the_first_one(): void
    {
        $this->boot();
        $this->promo('A', 10);
        $this->promo('B', 25);

        try {
            self::assertSame(25.0, (float) ( new PaymentPromo() )->validate(self::PREFIX . 'B', 1, 100, true)['value']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_expired_code_is_refused_and_a_running_one_is_not(): void
    {
        $this->boot();
        $this->promo('PAST', 10, expiresAt: new DateTimeImmutable('-1 minute'));
        $this->promo('LATER', 10, expiresAt: new DateTimeImmutable('+1 hour'));

        try {
            self::assertSame('amount', ( new PaymentPromo() )->validate(self::PREFIX . 'LATER', 1, 100)['type']);
            $this->assertRefused(self::PREFIX . 'PAST', 'lk.promo_expired');
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_code_runs_until_its_expiry_second_and_not_at_it(): void
    {
        $this->boot();
        $this->promo('EDGE', 10, expiresAt: new DateTimeImmutable('2030-01-01 12:00:00'));

        try {
            $expiry = ( new PaymentPromo() )->get(self::PREFIX . 'EDGE')?->expires_at;
            self::assertInstanceOf(DateTimeImmutable::class, $expiry);

            self::assertSame(
                'amount',
                $this->at($expiry->modify('-1 second'))->validate(self::PREFIX . 'EDGE', 1, 100)['type'],
            );
            foreach ([$expiry, $expiry->modify('+1 second')] as $now) {
                try {
                    $this->at($now)->validate(self::PREFIX . 'EDGE', 1, 100);
                    self::fail('accepted at ' . $now->format(DATE_ATOM));
                } catch (PaymentPromoException $e) {
                    self::assertSame(__('lk.promo_expired'), $e->getMessage());
                }
            }
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_blank_code_is_empty_and_a_padded_one_is_found(): void
    {
        $this->boot();
        $this->promo('PAD', 10);

        try {
            self::assertSame('amount', ( new PaymentPromo() )->validate('  ' . self::PREFIX . 'PAD ', 1, 100)['type']);
            $this->assertRefused('', 'lk.promo_is_empty');
            $this->assertRefused('   ', 'lk.promo_is_empty');
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_code_without_a_minimum_takes_any_amount(): void
    {
        $this->boot();
        $this->promo('ANY', 10);

        try {
            self::assertSame('amount', ( new PaymentPromo() )->validate(self::PREFIX . 'ANY', 1, 0.01)['type']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_sum_to_pay_is_rounded_up_so_paying_it_is_enough(): void
    {
        $this->boot();
        $currency = new Currency();
        $currency->code = self::CURRENCY;
        $currency->minimum_value = 1;
        $currency->exchange_rate = 70;
        $currency->saveOrFail();
        $this->promo('MIN', 10, minimum: 500);

        try {
            // 500 / 70 = 7.142…: 7.14 would land 499.80 on the balance.
            ( new PaymentPromo() )->validate(self::PREFIX . 'MIN', 1, 7, currency: self::CURRENCY);
            self::fail('7 × 70 = 490 is under the threshold');
        } catch (PaymentPromoException $e) {
            self::assertStringContainsString('7.15', $e->getMessage());
        } finally {
            $this->cleanup();
        }
    }

    private function at(DateTimeImmutable $now): PaymentPromo
    {
        return new class($now) extends PaymentPromo {
            public function __construct(
                private readonly DateTimeImmutable $clock,
            ) {
            }

            protected function now(): DateTimeImmutable
            {
                return $this->clock;
            }
        };
    }

    private function assertRefused(string $code, string $reason): void
    {
        try {
            ( new PaymentPromo() )->validate($code, 1, 100);
            self::fail("accepted [{$code}]");
        } catch (PaymentPromoException $e) {
            self::assertSame(__($reason), $e->getMessage());
        }
    }

    private function promo(
        string $suffix,
        float $value,
        ?DateTimeImmutable $expiresAt = null,
        ?float $minimum = null,
    ): void {
        $promo = new PromoCode();
        $promo->code = self::PREFIX . $suffix;
        $promo->type = 'amount';
        $promo->value = $value;
        $promo->minimum_amount = $minimum;
        $promo->max_uses_per_user = 5;
        $promo->expires_at = $expiresAt;
        $promo->saveOrFail();
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->cleanup();
    }

    private function cleanup(): void
    {
        db()->delete('promo_codes', ['code' => ['like' => self::PREFIX . '%']])->run();
        db()->delete('currencies', ['code' => self::CURRENCY])->run();
    }
}
