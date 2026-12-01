<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;

final class TableStateTest extends FluteTestCase
{
    public function test_parses_namespaced_query(): void
    {
        $state = TableState::fromQuery(
            [
                'users_page' => '3',
                'users_sort' => 'created_at',
                'users_dir' => 'desc',
                'users_q' => '  john ',
                'users_filters' => ['role' => 'admin', 'evil' => 'x'],
            ],
            namespace: 'users',
            sortable: ['created_at', 'name'],
            filterKeys: ['role'],
        );

        self::assertSame(3, $state->page());
        self::assertSame('created_at', $state->sort());
        self::assertSame('desc', $state->direction());
        self::assertSame('john', $state->search());
        self::assertTrue($state->hasSearch());
        self::assertSame(['role' => 'admin'], $state->filters());
    }

    public function test_rejects_non_whitelisted_sort_and_bad_direction(): void
    {
        $state = TableState::fromQuery(
            ['p_sort' => 'password', 'p_dir' => 'sideways'],
            namespace: 'p',
            sortable: ['name'],
        );

        self::assertNull($state->sort());
        self::assertSame('asc', $state->direction());
    }

    public function test_page_is_clamped_and_perpage_bounded(): void
    {
        $state = TableState::fromQuery(['page' => '-5', 'per_page' => '9999']);

        self::assertSame(1, $state->page());
        self::assertSame(200, $state->perPage());
        self::assertSame(0, $state->offset());
    }

    public function test_offset_uses_page_and_perpage(): void
    {
        $state = TableState::fromQuery(['page' => '3', 'per_page' => '10']);
        self::assertSame(20, $state->offset());
    }

    public function test_to_query_omits_defaults_and_reprefixes(): void
    {
        $state = TableState::fromQuery(['users_page' => '2', 'users_q' => 'a'], namespace: 'users');

        $query = $state->toQuery();
        self::assertSame('2', (string) $query['users_page']);
        self::assertSame('a', $query['users_q']);

        $first = $state->toQuery(['page' => 1]);
        self::assertArrayNotHasKey('users_page', $first);
    }
}
