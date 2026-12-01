<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Support;

use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Tests\Support\FluteTestCase;

/**
 * Strict bulk-selected ids: positive integers only, trimmed, de-duplicated; shared by every bulk handler.
 */
final class SelectedIdNormalizerTest extends FluteTestCase
{
    public function test_keeps_only_strict_positive_integers_and_trims(): void
    {
        $result = SelectedIdNormalizer::normalize([' 5 ', '8', 42]);

        self::assertSame([5, 8, 42], $result);
    }

    public function test_rejects_malformed_zero_negative_and_float_ids(): void
    {
        $result = SelectedIdNormalizer::normalize(['12abc', '0', '-1', '1.5', 'abc', '']);

        self::assertSame([], $result);
    }

    public function test_skips_non_scalar_elements(): void
    {
        $result = SelectedIdNormalizer::normalize(['7', ['9'], new \stdClass(), null, '11']);

        self::assertSame([7, 11], $result);
    }

    public function test_deduplicates_and_reindexes(): void
    {
        $result = SelectedIdNormalizer::normalize(['3', 3, '3', '4']);

        self::assertSame([3, 4], $result);
    }

    public function test_returns_empty_for_non_array_input(): void
    {
        self::assertSame([], SelectedIdNormalizer::normalize('5'));
        self::assertSame([], SelectedIdNormalizer::normalize(null));
        self::assertSame([], SelectedIdNormalizer::normalize(7));
    }
}
