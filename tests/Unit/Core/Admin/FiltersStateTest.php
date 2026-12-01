<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Layouts\Filters;
use Flute\Tests\Support\FluteTestCase;

final class FiltersStateTest extends FluteTestCase
{
    public function test_filters_treat_numeric_request_strings_as_default_values(): void
    {
        $filters = (new TestableFilters(['status' => '0', 'enabled' => '0']))
            ->select('status', 'Status', [0 => 'Any', 1 => 'Active'], 0)
            ->checkbox('enabled', 'Enabled', false);

        self::assertSame('0', $filters->getValue('status'));
        self::assertFalse($filters->getValue('enabled'));
        self::assertFalse($filters->hasActiveFilters());
    }

    public function test_date_range_with_zero_like_value_is_active(): void
    {
        $filters = ( new TestableFilters(['created_from' => '0']) )->dateRange('created', 'Created');

        self::assertTrue($filters->hasActiveFilters());
        self::assertSame(
            [
                'created_from' => '0',
                'created_to' => null,
            ],
            $filters->getValues(),
        );
    }
}

final class TestableFilters extends Filters
{
    /**
     * @param array<string, mixed> $requestInput
     */
    public function __construct(
        private readonly array $requestInput = [],
    ) {
    }

    protected function requestInput(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->requestInput) ? $this->requestInput[$name] : $default;
    }
}
