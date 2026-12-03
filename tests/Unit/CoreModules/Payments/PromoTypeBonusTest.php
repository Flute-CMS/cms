<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Enums\PromoType;
use Flute\Tests\Support\FluteTestCase;

final class PromoTypeBonusTest extends FluteTestCase
{
    public function test_percentage_bonus_is_rounded_to_cents(): void
    {
        self::assertSame(3.33, PromoType::Percentage->bonus(33.33, 10));
        self::assertSame(0.33, PromoType::Percentage->bonus(3.333, 10));
    }

    public function test_percentage_above_hundred_gives_no_bonus(): void
    {
        self::assertSame(0.0, PromoType::Percentage->bonus(100, 150));
    }

    public function test_flat_amount_bonus_is_returned_as_is(): void
    {
        self::assertSame(50.0, PromoType::Amount->bonus(1000, 50));
    }

    public function test_try_from_value_maps_known_and_rejects_unknown(): void
    {
        self::assertSame(PromoType::Percentage, PromoType::tryFromValue('percentage'));
        self::assertSame(PromoType::Amount, PromoType::tryFromValue('amount'));
        self::assertNull(PromoType::tryFromValue('unknown'));
        self::assertNull(PromoType::tryFromValue(null));
    }
}
