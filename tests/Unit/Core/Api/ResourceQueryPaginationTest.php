<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Query\ResourceQuery;
use Flute\Tests\Support\Api\ApiContractQueryDouble;
use Flute\Tests\Support\Api\ApiContractResourceDouble;
use Flute\Tests\Support\Api\ApiContractRowDouble;
use Flute\Tests\Support\Api\ApiContractSelectDouble;
use Flute\Tests\Support\FluteTestCase;

/**
 * Pins the published list contract: `meta` is exactly {page, per_page, total},
 * per_page defaults to 25 and is clamped to 100, and filter/sort inputs stay
 * inside the resource's allow-lists.
 */
final class ResourceQueryPaginationTest extends FluteTestCase
{
    protected function tearDown(): void
    {
        ApiContractQueryDouble::$select = null;

        parent::tearDown();
    }

    public function test_defaults_to_page_one_and_twenty_five_per_page(): void
    {
        $select = $this->seed(total: 312);

        $result = ( new ResourceQuery() )->run(new ApiContractResourceDouble(), []);

        self::assertSame(['page' => 1, 'per_page' => 25, 'total' => 312], $result['meta']);
        self::assertSame(['page', 'per_page', 'total'], array_keys($result['meta']));
        self::assertSame(25, $select->appliedLimit);
        self::assertSame(0, $select->appliedOffset);
    }

    public function test_per_page_is_clamped_to_one_hundred(): void
    {
        $select = $this->seed();

        $result = ( new ResourceQuery() )->run(new ApiContractResourceDouble(), ['per_page' => '5000']);

        self::assertSame(100, $result['meta']['per_page']);
        self::assertSame(100, $select->appliedLimit);
    }

    public function test_non_positive_paging_inputs_fall_back_to_the_first_page(): void
    {
        $select = $this->seed();

        $result = ( new ResourceQuery() )->run(new ApiContractResourceDouble(), ['page' => '0', 'per_page' => '0']);

        self::assertSame(1, $result['meta']['page']);
        self::assertSame(1, $result['meta']['per_page']);
        self::assertSame(0, $select->appliedOffset);
    }

    public function test_an_array_sort_or_an_overflowing_page_is_a_validation_error(): void
    {
        $this->seed();

        foreach ([['sort' => ['id']], ['page' => '922337203685477580']] as $params) {
            try {
                ( new ResourceQuery() )->run(new ApiContractResourceDouble(), $params);
                self::fail('Expected validation_failed for ' . json_encode($params));
            } catch (ApiException $e) {
                self::assertSame('validation_failed', $e->errorCode);
                self::assertSame(422, $e->httpStatus);
            }
        }
    }

    public function test_offset_follows_page_and_per_page(): void
    {
        $select = $this->seed();

        $result = ( new ResourceQuery() )->run(new ApiContractResourceDouble(), ['page' => '3', 'per_page' => '10']);

        self::assertSame(3, $result['meta']['page']);
        self::assertSame(10, $select->appliedLimit);
        self::assertSame(20, $select->appliedOffset);
    }

    public function test_rows_are_serialized_without_sensitive_or_hidden_fields(): void
    {
        $row = new ApiContractRowDouble();
        $row->id = 4;
        $row->name = 'visible';
        $row->secret = 'do-not-ship';
        $row->hidden_note = 'internal';

        $this->seed(rows: [$row], total: 1);

        $result = ( new ResourceQuery() )->run(new ApiContractResourceDouble(), []);

        self::assertSame([['id' => 4, 'name' => 'visible']], $result['data']);
    }

    public function test_unknown_filters_and_sorts_are_dropped_not_rejected(): void
    {
        $select = $this->seed();

        ( new ResourceQuery() )->run(new ApiContractResourceDouble(), [
            'filter' => ['name' => 'kept', 'password' => 'dropped', 'array' => ['dropped']],
            'sort' => '-not_a_column',
        ]);

        self::assertSame(['name' => 'kept'], $select->wheres);
        self::assertSame([['id', 'DESC']], $select->orders, 'An unknown sort column falls back to defaultSort().');
    }

    public function test_allow_listed_descending_sort_is_applied(): void
    {
        $select = $this->seed();

        ( new ResourceQuery() )->run(new ApiContractResourceDouble(), ['sort' => '-name']);

        self::assertSame([['name', 'DESC']], $select->orders);
    }

    public function test_a_descending_default_sort_orders_by_its_column(): void
    {
        $select = $this->seed();
        $resource = new class extends ApiContractResourceDouble {
            public function defaultSort(): string
            {
                return '-name';
            }
        };

        ( new ResourceQuery() )->run($resource, []);

        self::assertSame([['name', 'DESC']], $select->orders);
    }

    /** @param list<object> $rows */
    private function seed(array $rows = [], int $total = 0): ApiContractSelectDouble
    {
        $select = new ApiContractSelectDouble($rows, $total);
        ApiContractQueryDouble::$select = $select;

        return $select;
    }
}
