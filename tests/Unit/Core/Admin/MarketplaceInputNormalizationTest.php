<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

/**
 * Slug sanitisation: MarketplaceCatalog::sanitizeSlug(); filter guards: TableState::fromQuery().
 */
final class MarketplaceInputNormalizationTest extends FluteTestCase
{
    public function test_filter_values_reject_arrays_and_search_is_trimmed(): void
    {
        $state = TableState::fromQuery(
            [
                'marketplace-table_q' => ' paid ',
                'marketplace-table_filters' => [
                    'price' => ['featured'], // non-scalar -> rejected
                    'status' => ' installed ',
                ],
            ],
            'marketplace-table',
            ['name', 'downloads', 'version'],
            ['status', 'price', 'category'],
        );

        self::assertSame('paid', $state->search());

        // Array filter values are dropped.
        self::assertArrayNotHasKey('price', $state->filters());

        // Scalar filter values are trimmed and capped by TableState.
        self::assertSame('installed', $state->filters()['status']);
    }

    public function test_product_slug_normalization_accepts_only_safe_slug_shape(): void
    {
        self::assertSame('shop-addon_2', $this->sanitizeSlug(' shop-addon_2 '));
        self::assertSame('', $this->sanitizeSlug('../shop'));
        self::assertSame('', $this->sanitizeSlug(str_repeat('a', 129)));
    }

    private function sanitizeSlug(string $value): string
    {
        $method = new ReflectionMethod(MarketplaceCatalog::class, 'sanitizeSlug');
        $method->setAccessible(true);

        $catalog = ( new \ReflectionClass(MarketplaceCatalog::class) )->newInstanceWithoutConstructor();

        return $method->invoke($catalog, $value);
    }
}
