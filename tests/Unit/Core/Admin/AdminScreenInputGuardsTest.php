<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Dashboard\Services\DashboardService;
use Flute\Admin\Packages\Logs\Queries\LogFileListQuery;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Admin list input guards at their current homes. Not guarded any more: the 200-char search cap with NUL/CR/LF stripping;
 * search is only trimmed. Bulk selections go through SelectedIdNormalizer.
 */
final class AdminScreenInputGuardsTest extends FluteTestCase
{
    public function test_dashboard_periods_reject_arrays_and_unknown_values(): void
    {
        $service = ( new ReflectionClass(DashboardService::class) )->newInstanceWithoutConstructor();
        $normalize = new ReflectionMethod($service, 'normalizeDashboardPeriod');

        self::assertSame('7d', $normalize->invoke($service, ['90d'], '7d'));
        self::assertSame('7d', $normalize->invoke($service, ' forever ', '7d'));
        self::assertSame('all', $normalize->invoke($service, ' all ', '7d'));
        self::assertSame('30d', $normalize->invoke($service, '30d', '7d'));
    }

    public function test_log_level_filter_accepts_only_known_levels(): void
    {
        $query = ( new ReflectionClass(LogFileListQuery::class) )->newInstanceWithoutConstructor();
        $normalizeLevel = new ReflectionMethod($query, 'normalizeLevel');

        self::assertSame('error', $normalizeLevel->invoke($query, ' ERROR '));
        self::assertSame('', $normalizeLevel->invoke($query, 'fatal'));
        self::assertSame('', $normalizeLevel->invoke($query, '../error'));
        self::assertSame('', $normalizeLevel->invoke($query, ''));
    }

    public function test_log_level_filter_drops_non_scalar_request_values(): void
    {
        // Only scalar filter values survive TableState parsing, so an array level never reaches the query.
        $arrayLevel = TableState::fromQuery(
            ['filters' => ['level' => ['error']]],
            namespace: '',
            sortable: [],
            filterKeys: ['level'],
        );
        self::assertArrayNotHasKey('level', $arrayLevel->filters());

        $scalarLevel = TableState::fromQuery(
            ['filters' => ['level' => ' ERROR ']],
            namespace: '',
            sortable: [],
            filterKeys: ['level'],
        );
        // Scalar filter values are trimmed by TableState.
        self::assertSame('ERROR', $scalarLevel->filters()['level']);
    }

    public function test_log_search_query_is_trimmed_by_table_state(): void
    {
        // TableState trims the q parameter.
        $state = TableState::fromQuery(['q' => '   token search   '], namespace: '');
        self::assertSame('token search', $state->search());

        $empty = TableState::fromQuery(['q' => '   '], namespace: '');
        self::assertSame('', $empty->search());
    }

    public function test_bulk_selection_keeps_positive_decimal_ids_once_in_order(): void
    {
        self::assertSame(
            [7, 9, 12, 3, 5],
            SelectedIdNormalizer::normalize([
                'a' => '7',
                ' 9 ',
                12,
                '0',
                '-5',
                null,
                'abc',
                '1e3',
                '0x1A',
                '007',
                '12abc',
                "1\n2",
                3.0,
                3.5,
                [5],
                '5',
                '7',
            ]),
        );
    }

    public function test_bulk_selection_that_is_not_a_list_selects_nothing(): void
    {
        foreach (['7', 7, null, '', '1,2,3'] as $selected) {
            self::assertSame([], SelectedIdNormalizer::normalize($selected));
        }
    }

    public function test_bulk_selection_of_ten_thousand_ids_keeps_each_once(): void
    {
        $ids = range(1, 10000);
        $posted = array_map('strval', [...$ids, ...array_reverse($ids)]);

        self::assertSame($ids, SelectedIdNormalizer::normalize($posted));
    }
}
