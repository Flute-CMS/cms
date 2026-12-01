<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Table;

use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;

/**
 * Free-text guards applied centrally by TableState::fromQuery() for every admin table.
 */
final class TableStateSanitizationTest extends FluteTestCase
{
    public function test_search_strips_control_chars_and_collapses_whitespace(): void
    {
        $state = TableState::fromQuery(['q' => "foo\r\n\tbar   baz"]);

        self::assertSame('foo bar baz', $state->search());
    }

    public function test_search_is_capped_at_200_chars(): void
    {
        $state = TableState::fromQuery(['q' => str_repeat('a', 250)]);

        self::assertSame(200, mb_strlen($state->search()));
    }

    public function test_search_is_empty_for_non_scalar_query(): void
    {
        $state = TableState::fromQuery(['q' => ['injected']]);

        self::assertSame('', $state->search());
    }

    public function test_string_filter_value_is_trimmed_and_capped_at_255(): void
    {
        $state = TableState::fromQuery(['filters' => ['status' => '  ' . str_repeat('x', 300) . '  ']], filterKeys: [
            'status',
        ]);

        self::assertSame(255, mb_strlen($state->filters()['status']));
    }

    public function test_numeric_filter_value_keeps_native_type(): void
    {
        $state = TableState::fromQuery(['filters' => ['price' => 100]], filterKeys: ['price']);

        self::assertSame(100, $state->filters()['price']);
    }

    public function test_non_scalar_filter_value_is_dropped(): void
    {
        $state = TableState::fromQuery(['filters' => ['status' => ['array-injection']]], filterKeys: ['status']);

        self::assertArrayNotHasKey('status', $state->filters());
    }
}
