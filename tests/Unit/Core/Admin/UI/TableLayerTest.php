<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;

/** Test-local row shape with a unique name to avoid cross-file redeclare. */
final class TableFakeRow
{
    /** @return array<string, mixed> */
    public static function user(): array
    {
        return ['id' => 7, 'name' => 'Bob', 'profile' => ['country' => 'US']];
    }
}

final class TableLayerTest extends FluteTestCase
{
    public function test_table_type_and_defaults(): void
    {
        $table = Table::make('users');

        self::assertSame('table', $table->getType());
        self::assertSame('users', $table->getId());
        self::assertFalse($table->isSelectable());
        self::assertSame(0, $table->getTotal());
    }

    public function test_from_query_builds_namespaced_state(): void
    {
        $table = Table::make('users')
            ->columns([
                Column::make('name')->sortable(),
                Column::make('created_at')->sortable(),
            ])
            ->searchable(['name'])
            ->filterKeys(['role'])
            ->fromQuery([
                'users_page' => '3',
                'users_sort' => 'created_at',
                'users_dir' => 'desc',
                'users_q' => '  john ',
                'users_filters' => ['role' => 'admin'],
            ]);

        $state = $table->getState();

        self::assertInstanceOf(TableState::class, $state);
        self::assertSame(3, $state->page());
        self::assertSame('created_at', $state->sort());
        self::assertSame('desc', $state->direction());
        self::assertSame('john', $state->search());
        self::assertSame(['role' => 'admin'], $state->filters());
    }

    public function test_non_whitelisted_sort_is_ignored(): void
    {
        $table = Table::make('users')
            ->columns([Column::make('name')->sortable()])
            ->fromQuery(['users_sort' => 'password']);

        // 'password' is not a sortable column, so TableState drops it.
        self::assertNull($table->getState()->sort());
    }

    public function test_columns_marked_sortable_feed_allow_list(): void
    {
        $table = Table::make('t')->columns([
            Column::make('name')->sortable(),
            Column::make('secret'),
        ]);

        self::assertContains('name', $table->sortableColumns());
        self::assertNotContains('secret', $table->sortableColumns());
    }

    public function test_default_state_when_none_supplied(): void
    {
        $table = Table::make('t');

        self::assertSame(1, $table->getState()->page());
    }

    public function test_state_setter_overrides(): void
    {
        $state = TableState::fromQuery(['t_page' => '5'], 't');
        $table = Table::make('t')->state($state);

        self::assertSame(5, $table->getState()->page());
    }

    public function test_column_format_uses_render_callable(): void
    {
        $col = Column::make('name')->render(static fn($value, $row) => '<b>' . strtoupper((string) $value) . '</b>');
        $row = ['name' => 'bob'];

        self::assertTrue($col->hasRenderer());
        self::assertSame('<b>BOB</b>', $col->format($col->value($row), $row));
    }

    public function test_column_format_falls_back_to_string_cast(): void
    {
        $col = Column::make('count');

        self::assertFalse($col->hasRenderer());
        self::assertSame('42', $col->format(42, ['count' => 42]));
        self::assertSame('', $col->format(null, []));
        self::assertSame('1', $col->format(true, []));
    }

    public function test_column_value_reads_row_key(): void
    {
        $row = TableFakeRow::user();

        self::assertSame('Bob', Column::make('name')->value($row));
        self::assertNull(Column::make('missing')->value($row));
    }

    public function test_column_render_can_read_nested_row_key(): void
    {
        $col = Column::make('profile')->render(
            static fn($value, $row) => (string) ( $row['profile']['country'] ?? '?' ),
        );
        $row = TableFakeRow::user();

        self::assertSame('US', $col->format($col->value($row), $row));
    }

    public function test_pagination_query_round_trips_and_drops_page_one(): void
    {
        $table = Table::make('users')
            ->columns([Column::make('name')->sortable()])
            ->fromQuery(['users_page' => '4', 'users_q' => 'abc']);

        $next = $table->paginationQuery(['page' => 5]);
        self::assertSame('5', (string) $next['users_page']);
        self::assertSame('abc', $next['users_q']);

        $first = $table->paginationQuery(['page' => 1]);
        self::assertArrayNotHasKey('users_page', $first);
    }

    public function test_sort_query_toggles_direction(): void
    {
        $table = Table::make('users')
            ->columns([Column::make('name')->sortable()])
            ->fromQuery(['users_sort' => 'name', 'users_dir' => 'asc']);

        self::assertSame('desc', $table->sortQuery('name')['users_dir']);

        self::assertSame('name', $table->sortQuery('name')['users_sort']);
    }

    public function test_a_column_of_numbers_is_sorted_from_the_largest_first(): void
    {
        $table = Table::make('users')->columns([
            Column::make('name')->sortable(),
            Column::make('sold')->align('right')->sortable(),
        ]);

        self::assertSame('desc', $table->sortQuery('sold')['users_dir']);
        self::assertSame('asc', $table->sortQuery('name')['users_dir']);
    }

    public function test_total_and_page_count(): void
    {
        $table = Table::make('t')->total(57)->fromQuery(['t_per_page' => '25']);

        self::assertSame(57, $table->getTotal());
        self::assertSame(3, $table->pageCount());
    }

    public function test_selectable_toggles(): void
    {
        self::assertTrue(Table::make('t')->selectable()->isSelectable());
        self::assertFalse(Table::make('t')->selectable(false)->isSelectable());
    }

    public function test_row_action_holds_name_and_confirmation_meta(): void
    {
        $action = RowAction::make('delete', 'Delete')
            ->icon('sl.linear.trash-bin-minimalistic')
            ->color('danger')
            ->confirmText('Really delete?')
            ->permission('admin.users.delete');

        self::assertSame('delete', $action->name());
        self::assertSame('table-row-action', $action->getType());
        self::assertSame('Delete', $action->getProp('label'));
        self::assertSame('sl.linear.trash-bin-minimalistic', $action->getProp('icon'));
        self::assertSame('danger', $action->getProp('color'));
        self::assertTrue($action->needsConfirmation());
        self::assertSame('Really delete?', $action->getProp('confirmText'));
        self::assertSame('admin.users.delete', $action->getProp('permission'));
    }

    public function test_bulk_action_holds_name_and_confirmation_meta(): void
    {
        $action = BulkAction::make('ban', 'Ban')->requiresConfirmation();

        self::assertSame('ban', $action->name());
        self::assertSame('table-bulk-action', $action->getType());
        self::assertTrue($action->needsConfirmation());
    }

    public function test_row_and_bulk_actions_registered_on_table(): void
    {
        $table = Table::make('users')
            ->rowActions([RowAction::make('edit')])
            ->bulkActions([BulkAction::make('delete')]);

        self::assertCount(1, $table->getRowActions());
        self::assertCount(1, $table->getBulkActions());
        self::assertSame('edit', $table->getRowActions()[0]->name());
    }

    public function test_filters_feed_allow_list_and_state(): void
    {
        $table = Table::make('users')
            ->filters([
                Filter::make('role', 'Role')->options(['admin' => 'Admin'])->type('select'),
            ])
            ->fromQuery(['users_filters' => ['role' => 'admin', 'evil' => 'x']]);

        self::assertContains('role', $table->getFilterKeys());
        self::assertSame(['role' => 'admin'], $table->getState()->filters());
        self::assertSame('select', $table->getFilters()[0]->controlType());
    }

    public function test_filter_type_falls_back_to_select_on_unknown(): void
    {
        self::assertSame('select', Filter::make('x', 'X')->type('weird')->controlType());
        self::assertSame('bool', Filter::make('y', 'Y')->type('bool')->controlType());
    }

    public function test_a_short_list_is_searched_by_its_listed_cells_whatever_the_case(): void
    {
        $rows = [
            ['id' => 'stats', 'title' => 'Сезон статистики', 'note' => 'ban'],
            ['id' => 'ban', 'title' => 'Блокировка', 'note' => ''],
        ];

        $state = TableState::fromQuery(['t_q' => '  БЛОК '], 't');

        self::assertSame([$rows[1]], $state->matching($rows, ['title']));
        self::assertSame($rows, TableState::fromQuery([], 't')->matching($rows, ['title']));
        self::assertSame([], $state->matching($rows, ['id', 'note']));
    }
}
