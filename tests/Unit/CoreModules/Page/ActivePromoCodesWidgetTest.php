<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page;

use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Modules\Page\Widgets\ActivePromoCodesWidget;
use Flute\Tests\Support\FluteTestCase;

final class ActivePromoCodesWidgetTest extends FluteTestCase
{
    public function test_each_buyers_uses_are_counted_per_user(): void
    {
        $code = new PromoCode();
        $code->id = 1;
        $code->max_uses_per_user = 1;

        $data = ActivePromoCodesWidget::promoData([$code], [1 => [7 => 2, 9 => 1], 2 => [7 => 5]])[0];

        self::assertSame(3, $data['usage_count']);
        self::assertSame([7 => 2, 9 => 1], $data['user_usage_map']);
        self::assertSame([], ActivePromoCodesWidget::visibleIds([$data], 7, [], time()));
        self::assertSame([1], ActivePromoCodesWidget::visibleIds([$data], 8, [], time()));
    }

    public function test_role_limited_code_is_hidden_from_guests_and_other_roles(): void
    {
        $row = [
            'id' => 5,
            'expires_at' => null,
            'max_usages' => null,
            'max_uses_per_user' => 1,
            'usage_count' => 0,
            'role_ids' => [3],
            'user_usage_map' => [],
        ];

        self::assertSame([], ActivePromoCodesWidget::visibleIds([$row], null, [], time()));
        self::assertSame([], ActivePromoCodesWidget::visibleIds([$row], 7, [2], time()));
        self::assertSame([5], ActivePromoCodesWidget::visibleIds([$row], 7, [3], time()));
        self::assertSame([5], ActivePromoCodesWidget::visibleIds([['role_ids' => []] + $row], null, [], time()));
    }
}
