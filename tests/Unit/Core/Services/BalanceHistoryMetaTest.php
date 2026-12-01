<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Support\FluteTestCase;

final class BalanceHistoryMetaTest extends FluteTestCase
{
    public function test_builder_preserves_typed_balance_history_fields(): void
    {
        $meta = BalanceHistoryMeta::make()
            ->itemId('vip-30')
            ->itemName('VIP 30')
            ->url('/shop/vip')
            ->serverId(7)
            ->invoiceId(42)
            ->promoCodeId(5)
            ->discount(15.5, 'percentage');

        self::assertSame(
            [
                'item_id' => 'vip-30',
                'item_name' => 'VIP 30',
                'url' => '/shop/vip',
                'server_id' => 7,
                'invoice_id' => 42,
                'promo_code_id' => 5,
                'discount' => ['value' => 15.5, 'type' => 'percentage'],
            ],
            $meta->toArray(),
        );
        self::assertFalse($meta->isEmpty());
    }

    public function test_from_array_and_get_distinguish_null_from_missing_key(): void
    {
        $meta = BalanceHistoryMeta::fromArray(['note' => null, 'count' => 0]);

        self::assertTrue($meta->has('note'));
        self::assertNull($meta->get('note', 'fallback'));
        self::assertSame(0, $meta->get('count', 10));
        self::assertSame('fallback', $meta->get('missing', 'fallback'));
        self::assertTrue(BalanceHistoryMeta::fromArray(null)->isEmpty());
    }
}
