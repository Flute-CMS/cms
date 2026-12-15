<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

use Flute\Admin\UI\Schema\Component;

/**
 * A paginated, sortable, filterable, selectable data grid. Query-state parsing is delegated entirely to TableState.
 */
final class Table extends Component
{
    use GroupsRows;

    private ?TableState $state = null;

    /** @var iterable<array<string, mixed>> */
    private iterable $rows = [];

    /** @var string[] */
    private array $sortableCols = [];

    /** @var string[] */
    private array $searchableCols = [];

    /** @var string[] */
    private array $filterKeys = [];

    /** @var list<RowAction> */
    private array $rowActions = [];

    /** @var list<BulkAction> */
    private array $bulkActions = [];

    /** @var list<Filter> */
    private array $filters = [];

    public function __construct(string $id)
    {
        parent::__construct('table', $id);

        $this->prop('selectable', false);
        $this->prop('total', 0);
        $this->prop('emptyText', 'No records found.');
    }

    /**
     * Signature-compatible with {@see Component::make()} (the second arg is
     * ignored — a table's id is its only identity and its query namespace).
     */
    public static function make(string $id, ?string $ignored = null): static
    {
        return new static($id);
    }

    /**
     * @param iterable<Column> $columns
     */
    public function columns(iterable $columns): static
    {
        foreach ($columns as $column) {
            $this->child($column);

            if ($column instanceof Column && $column->isSortable()) {
                $this->sortableCols[] = $column->key();
            }
        }

        return $this;
    }

    /**
     * @return list<Column>
     */
    public function getColumns(): array
    {
        $columns = [];

        foreach ($this->getChildren() as $child) {
            if ($child instanceof Column) {
                $columns[] = $child;
            }
        }

        return $columns;
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     */
    public function rows(iterable $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    public function getRows(): iterable
    {
        return $this->rows;
    }

    /**
     * Supply a pre-built TableState (e.g. when the caller parsed the query).
     */
    public function state(TableState $state): static
    {
        $this->state = $state;

        return $this;
    }

    /**
     * Build the TableState from a raw request query using this table's id as the
     * namespace and the configured sortable/filter allow-lists.
     *
     * @param array<string, mixed> $query
     */
    public function fromQuery(array $query, int $defaultPerPage = 25): static
    {
        $this->state = TableState::fromQuery(
            $query,
            (string) $this->getId(),
            $this->sortableCols,
            $this->filterKeys,
            $defaultPerPage,
        );

        return $this;
    }

    public function getState(): TableState
    {
        if ($this->state === null) {
            $this->state = TableState::fromQuery([], (string) $this->getId(), $this->sortableCols, $this->filterKeys);
        }

        return $this->state;
    }

    /**
     * @param string[] $cols
     */
    public function searchable(array $cols): static
    {
        $this->searchableCols = array_values($cols);
        $this->prop('searchable', $this->searchableCols);

        return $this;
    }

    /**
     * @return string[]
     */
    public function searchableColumns(): array
    {
        return $this->searchableCols;
    }

    /**
     * Extend the sortable allow-list (columns marked sortable() are added too).
     *
     * @param string[] $cols
     */
    public function sortable(array $cols): static
    {
        $this->sortableCols = array_values(array_unique(array_merge($this->sortableCols, $cols)));

        return $this;
    }

    /**
     * @return string[]
     */
    public function sortableColumns(): array
    {
        return $this->sortableCols;
    }

    /**
     * Filter allow-list (keys whose `*_filters[key]` values survive parsing).
     *
     * @param string[] $keys
     */
    public function filterKeys(array $keys): static
    {
        $this->filterKeys = array_values(array_unique(array_merge($this->filterKeys, $keys)));

        return $this;
    }

    /**
     * @return string[]
     */
    public function getFilterKeys(): array
    {
        return $this->filterKeys;
    }

    /**
     * Register filter descriptors (their keys are added to the allow-list).
     *
     * @param iterable<Filter> $filters
     */
    public function filters(iterable $filters): static
    {
        foreach ($filters as $filter) {
            if (!$filter instanceof Filter) {
                continue;
            }

            $this->filters[] = $filter;
            $this->filterKeys[] = $filter->key();
        }

        $this->filterKeys = array_values(array_unique($this->filterKeys));

        return $this;
    }

    /**
     * @return list<Filter>
     */
    public function getFilters(): array
    {
        return $this->filters;
    }

    /**
     * @param iterable<RowAction> $actions
     */
    public function rowActions(iterable $actions): static
    {
        foreach ($actions as $action) {
            if ($action instanceof RowAction) {
                $this->rowActions[] = $action;
            }
        }

        return $this;
    }

    /**
     * @return list<RowAction>
     */
    public function getRowActions(): array
    {
        return $this->rowActions;
    }

    /**
     * @param iterable<BulkAction> $actions
     */
    public function bulkActions(iterable $actions): static
    {
        foreach ($actions as $action) {
            if ($action instanceof BulkAction) {
                $this->bulkActions[] = $action;
            }
        }

        return $this;
    }

    /**
     * @return list<BulkAction>
     */
    public function getBulkActions(): array
    {
        return $this->bulkActions;
    }

    public function rowSurface(?string $surfaceId): static
    {
        return $this->prop('rowSurface', $surfaceId);
    }

    public function getRowSurface(): ?string
    {
        $surface = $this->getProp('rowSurface');

        return is_string($surface) && $surface !== '' ? $surface : null;
    }

    /**
     * Clicking a row expands a panel underneath it, filled from the given surface on first open.
     */
    public function expandable(?string $surfaceId): static
    {
        return $this->prop('expandable', $surfaceId);
    }

    public function getExpandable(): ?string
    {
        $surface = $this->getProp('expandable');

        return is_string($surface) && $surface !== '' ? $surface : null;
    }

    /**
     * Section title above the toolbar, for pages hosting several tables. Do NOT set it when the table is the only thing under the page header; it repeats the title.
     */
    public function header(string $title, ?string $description = null): static
    {
        $this->prop('headerTitle', $title);

        return $this->prop('headerDescription', $description);
    }

    /**
     * An action of the whole block, in line with its title: opens a quick-action window. Called again, adds another.
     *
     * @param array<string, mixed> $params
     */
    public function headerAction(
        string $label,
        string $surface,
        array $params = [],
        ?string $icon = null,
        string $variant = 'secondary',
    ): static {
        return $this->prop('headerActions', [
            ...( (array) $this->getProp('headerActions', []) ),
            ['label' => $label, 'surface' => $surface, 'params' => $params, 'icon' => $icon, 'variant' => $variant],
        ]);
    }

    /** A header button that opens another page. */
    public function headerLink(string $label, string $href, ?string $icon = null): static
    {
        return $this->prop('headerActions', [
            ...( (array) $this->getProp('headerActions', []) ),
            ['label' => $label, 'href' => $href, 'icon' => $icon],
        ]);
    }

    /**
     * A header button that posts a surface action at once (a recount, a re-check), without opening anything.
     *
     * @param array<string, scalar> $fields
     */
    public function headerPost(string $label, string $url, array $fields = []): static
    {
        return $this->prop('headerActions', [
            ...( (array) $this->getProp('headerActions', []) ),
            ['label' => $label, 'post' => $url, 'fields' => $fields],
        ]);
    }

    /**
     * Card-grid presentation: rows render as cards via the given Blade view
     * (receives $row) instead of a <table>. Toolbar, filters, selection, bulk
     * bar, pagination and row surfaces keep working unchanged.
     *
     * @param array<string, mixed> $data extra view data passed to every card
     */
    public function cardView(string $view, array $data = []): static
    {
        $this->prop('cardViewData', $data);

        return $this->prop('cardView', $view);
    }

    public function getCardView(): ?string
    {
        $view = $this->getProp('cardView');

        return is_string($view) && $view !== '' ? $view : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getCardViewData(): array
    {
        return (array) $this->getProp('cardViewData', []);
    }

    /**
     * Custom empty-state view (page onboarding: icon + CTA buttons) rendered
     * instead of the default table-empty partial when there are no rows.
     *
     * @param array<string, mixed> $data
     */
    public function emptyView(string $view, array $data = []): static
    {
        $this->prop('emptyViewData', $data);

        return $this->prop('emptyView', $view);
    }

    public function getEmptyView(): ?string
    {
        $view = $this->getProp('emptyView');

        return is_string($view) && $view !== '' ? $view : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getEmptyViewData(): array
    {
        return (array) $this->getProp('emptyViewData', []);
    }

    public function selectable(bool $selectable = true): static
    {
        return $this->prop('selectable', $selectable);
    }

    public function isSelectable(): bool
    {
        return (bool) $this->getProp('selectable', false);
    }

    public function emptyText(string $text): static
    {
        return $this->prop('emptyText', $text);
    }

    /**
     * Show the pagination footer (record counter + per-page select). Turn it off
     * for a fixed, embedded list (a card or tab panel) where every row is
     * already on screen and the counter is noise.
     */
    public function footer(bool $show = true): static
    {
        return $this->prop('footer', $show);
    }

    public function showsFooter(): bool
    {
        return (bool) $this->getProp('footer', true);
    }

    public function total(int $total): static
    {
        return $this->prop('total', max(0, $total));
    }

    public function getTotal(): int
    {
        return (int) $this->getProp('total', 0);
    }

    /**
     * Total page count derived from total/perPage (at least 1).
     */
    public function pageCount(): int
    {
        $perPage = $this->getState()->perPage();

        return max(1, (int) ceil($this->getTotal() / $perPage));
    }

    /**
     * Build a namespaced query array for a pagination/sort/filter link by
     * applying un-prefixed overrides on top of the current state. Delegates to
     * {@see TableState::toQuery()} so default-dropping/prefixing stays single-source.
     *
     * @param array<string, mixed> $overrides un-prefixed keys (page, sort, dir, q, filters)
     * @return array<string, mixed>
     */
    public function paginationQuery(array $overrides = []): array
    {
        return $this->getState()->toQuery($overrides);
    }

    /**
     * Compute the next sort query for a given column header link: clicking the
     * active column toggles asc<->desc, clicking another sorts it asc, or desc
     * when it is right-aligned: a column of numbers is opened for its largest.
     *
     * @return array<string, mixed>
     */
    public function sortQuery(string $column): array
    {
        $state = $this->getState();
        if ($state->sort() === $column) {
            $direction = $state->direction() === 'asc' ? 'desc' : 'asc';
        } else {
            $direction = 'asc';
            foreach ($this->getColumns() as $candidate) {
                if ($candidate->key() === $column && $candidate->getProp('align') === 'right') {
                    $direction = 'desc';
                }
            }
        }

        return $this->paginationQuery(['sort' => $column, 'dir' => $direction, 'page' => 1]);
    }
}
