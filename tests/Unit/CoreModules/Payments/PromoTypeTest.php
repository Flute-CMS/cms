<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Enums\PromoType;
use PHPUnit\Framework\TestCase;

final class PromoTypeTest extends TestCase
{
    public function test_bonus_amount_returns_flat_value_regardless_of_amount(): void
    {
        $type = PromoType::Amount;

        $bonus = $type->bonus(500.0, 50.0);

        self::assertSame(50.0, $bonus);
    }

    public function test_bonus_percentage_returns_proportional_value(): void
    {
        $type = PromoType::Percentage;

        $bonus = $type->bonus(200.0, 25.0);

        self::assertSame(50.0, $bonus);
    }

    public function test_bonus_percentage_above_hundred_returns_zero(): void
    {
        $type = PromoType::Percentage;

        $bonus = $type->bonus(200.0, 150.0);

        self::assertSame(0.0, $bonus);
    }

    public function test_bonus_percentage_exactly_hundred_returns_full_amount(): void
    {
        $type = PromoType::Percentage;

        $bonus = $type->bonus(80.0, 100.0);

        self::assertSame(80.0, $bonus);
    }

    public function test_bonus_percentage_with_zero_amount_returns_zero(): void
    {
        $type = PromoType::Percentage;

        $bonus = $type->bonus(0.0, 50.0);

        self::assertSame(0.0, $bonus);
    }

    public function test_bonus_accepts_integer_inputs(): void
    {
        $type = PromoType::Percentage;

        $bonus = $type->bonus(100, 10);

        self::assertSame(10.0, $bonus);
    }

    public function test_try_from_value_resolves_known_amount_string(): void
    {
        $resolved = PromoType::tryFromValue('amount');

        self::assertSame(PromoType::Amount, $resolved);
    }

    public function test_try_from_value_resolves_known_percentage_string(): void
    {
        $resolved = PromoType::tryFromValue('percentage');

        self::assertSame(PromoType::Percentage, $resolved);
    }

    public function test_try_from_value_returns_null_for_unknown_string(): void
    {
        $resolved = PromoType::tryFromValue('fixed');

        self::assertNull($resolved);
    }

    public function test_try_from_value_returns_null_for_non_string(): void
    {
        $resolved = PromoType::tryFromValue(null);

        self::assertNull($resolved);
    }

    public function test_backing_values_match_legacy_strings(): void
    {
        self::assertSame('amount', PromoType::Amount->value);
        self::assertSame('percentage', PromoType::Percentage->value);
    }
}
