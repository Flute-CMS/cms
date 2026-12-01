<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use PHPUnit\Framework\TestCase;

/**
 * Auto rates once stored the API quote as-is: with RUB as the anchor USD became 0.011, so $10 credited 0.11.
 */
final class CurrencyAutoRateTest extends TestCase
{
    public function test_rate_is_balance_per_one_unit_of_the_currency(): void
    {
        // Anchor RUB = 1 balance unit; the API says 1 RUB = 0.0125 USD → 1 USD = 80 RUB.
        self::assertSame(80.0, CurrencyRateService::balancePerUnit(1.0, 0.0125));
        // Anchor rate scales the result: 1 RUB = 2 on the balance → 1 USD = 160.
        self::assertSame(160.0, CurrencyRateService::balancePerUnit(2.0, 0.0125));
    }

    public function test_markup_gives_the_player_less_balance(): void
    {
        self::assertSame(80.0, CurrencyRateService::balancePerUnit(1.0, 0.0125, 25) * 1.25);
        self::assertLessThan(80.0, CurrencyRateService::balancePerUnit(1.0, 0.0125, 5));
    }

    public function test_bad_input_yields_no_rate(): void
    {
        self::assertSame(0.0, CurrencyRateService::balancePerUnit(1.0, 0.0));
        self::assertSame(0.0, CurrencyRateService::balancePerUnit(0.0, 0.5));
    }

    public function test_a_weak_currency_keeps_a_rate_the_column_can_hold(): void
    {
        // Anchor USD = 1 balance unit; 1 USD = 25 000 VND, so one dong is worth 0.00004.
        self::assertSame(0.00004, CurrencyRateService::balancePerUnit(1.0, 25000.0));
    }
}
