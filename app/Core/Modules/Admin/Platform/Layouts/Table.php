<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Cycle\Database\Query\SelectQuery;
use Cycle\ORM\Select;
use Flute\Admin\Platform\Commander;
use Flute\Admin\Platform\Concerns\ConfiguresEmptyState;
use Flute\Admin\Platform\Concerns\FiltersTableContent;
use Flute\Admin\Platform\Concerns\ManagesTableCommands;
use Flute\Admin\Platform\Fields\TD;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Collection;
use Spiral\Pagination\Paginator;

abstract class Table extends Layout
{
    private const EXPORT_ROW_LIMIT = 50000;

    use Commander, ManagesTableCommands {
        ManagesTableCommands::commandBar insteadof Commander;
    }
    use ConfiguresEmptyState;
    use FiltersTableContent;

    /** @var string */
    protected $template = 'admin::partials.layouts.table';

    /** @var \Flute\Admin\Platform\Repository */
    protected $query;

    /**
     * Query result key whose rows become the table rows.
     *
     * @var string|null
     */
    protected $target;

    /** @var string|null */
    protected $title;

    /** @var string|null */
    protected $description;

    /** @var positive-int */
    protected $perPage = 15;

    /** @var string|null */
    protected $sortColumn;

    /** @var string|null */
    protected $sortDirection;

    /** @var string|null */
    protected $querySortColumn;

    /** @var bool */
    protected $compact = false;

    /** @var bool */
    protected $exportable = false;

    /** @var string */
    protected $exportFilename = 'export';

    /** @var callable|null */
    protected $rowCallback = null;

    /**
     * Callback for processing the entire dataset before pagination.
     *
     * @var callable|null
     */
    protected $dataCallback = null;

    public function skeletonDescriptor(): array
    {
        return [
            'type' => 'table',
            'columns' => min(iterator_count($this->columns()), 6),
            'rows' => 5,
            'title' => $this->title,
            'searchable' => $this->searchable,
        ];
    }

    /**
     * @return Factory|\Illuminate\View\View|void
     */
    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return;
        }

        $tableId = $this->getTarget();

        $allColumns = collect($this->columns());

        $columns = $allColumns->filter(static fn(TD $column) => $column->isVisible());

        $columns->each(static function (TD $column) use ($tableId) {
            if ($column->isHiddenByUserPreference($tableId)) {
                $column->setAttribute('hidden', true);
            }

            $column->setAttribute('tableId', $tableId);
        });

        $total = collect($this->total())->filter(static fn(TD $column) => $column->isVisible());

        $content = $repository->getContent($tableId);

        $this->resolveSort($columns);

        if ($this->isSearchable() && $this->searchQuery) {
            $content = $this->applySearch($content);
        }

        if ($this->sortColumn) {
            $content = $this->applySort($content);
        }

        $perPage = $this->perPage;
        $currentPage = $repository->has('currentPage') ? $repository->get('currentPage') : $this->getCurrentPage();

        if ($content instanceof Select || $content instanceof SelectQuery) {
            $runQuery = static function (Select|SelectQuery $query) use ($perPage, $currentPage) {
                $paginator = (new Paginator($perPage))
                    ->withPage($currentPage)
                    ->withCount($query->count());
                $query->limit($paginator->getLimit());
                $query->offset($paginator->getOffset());

                return [
                    collect($query->fetchAll()),
                    $paginator->count(),
                    $paginator->countPages(),
                ];
            };

            try {
                [$rows, $totalItems, $totalPages] = $runQuery($content);
            } catch (\Throwable $e) {
                $isSqlError = $e instanceof \PDOException || str_contains((string) $e->getMessage(), 'SQLSTATE');

                if (!$isSqlError || !$this->sortColumn) {
                    throw $e;
                }

                logs()->warning('Admin Table sort fallback: ' . $e->getMessage(), [
                    'sortColumn' => $this->sortColumn,
                    'querySortColumn' => $this->querySortColumn,
                    'target' => $this->target,
                ]);

                $this->sortColumn = '';
                $this->querySortColumn = '';
                $content = $repository->getContent($tableId);
                if ($this->isSearchable() && $this->searchQuery) {
                    $content = $this->applySearch($content);
                }
                [$rows, $totalItems, $totalPages] = $runQuery($content);
            }
        } else {
            $collection = $this->getCollectionFromContent($content);
            $totalItems = $collection->count();
            $totalPages = (int) ceil($totalItems / $perPage);
            $rows = $collection->slice(( $currentPage - 1 ) * $perPage, $perPage)->values();
        }

        $rows = $this->applyRowCallbacks($rows, $content);

        return view($this->template, [
            'tableId' => $tableId,
            'repository' => $repository,
            'rows' => $rows,
            'columns' => $columns,
            'total' => $total,
            'iconNotFound' => $this->iconNotFound(),
            'textNotFound' => $this->textNotFound(),
            'subNotFound' => $this->subNotFound(),
            'buttonNotFound' => $this->buttonNotFound(),
            'searchable' => $this->isSearchable(),
            'searchValue' => $this->searchQuery,
            'compact' => $this->isCompact(),
            'bordered' => $this->bordered(),
            'hoverable' => $this->hoverable(),
            'onEachSide' => $this->onEachSide(),
            'showHeader' => $this->hasHeader($columns, collect($rows)),
            'title' => $this->title,
            'description' => $this->description,
            'commandBar' => $this->buildCommandBar($repository),
            'bulkBar' => $this->buildBulkBar($repository, $tableId),
            'paginator' => [
                'totalItems' => $totalItems,
                'totalPages' => $totalPages,
                'currentPage' => $currentPage,
                'perPage' => $perPage,
            ],
            'tableStorageKey' => 'tableSelection-' . $tableId,
            'exportable' => $this->isExportable(),
            'exportFilename' => $this->getExportFilename(),
        ]);
    }

    public function perPage(?int $perPage = null): self
    {
        if ($perPage !== null) {
            $this->perPage = max(1, $perPage);
        }

        return $this;
    }

    public function title(?string $title = null): self
    {
        $this->title = $title;

        return $this;
    }

    public function description(?string $description = null): self
    {
        $this->description = $description;

        return $this;
    }

    public function compact(bool $compact = true): self
    {
        $this->compact = $compact;

        return $this;
    }

    public function exportable(bool $exportable = true, string $filename = 'export'): self
    {
        $this->exportable = $exportable;
        $this->exportFilename = $filename;

        return $this;
    }

    public function getTarget(): string
    {
        return $this->target ?? 'default';
    }

    public function isExportable(): bool
    {
        return $this->exportable;
    }

    /** The table's sort from `?sort=` (only a visible column), else the column marked defaultSort. */
    protected function resolveSort(Collection $columns): void
    {
        $requestSort = request()->input('sort', '');

        if (empty($requestSort) || !is_string($requestSort)) {
            $defaultSortColumn = $columns->first(static fn(TD $column) => $column->getAttribute('defaultSort', false));
            if ($defaultSortColumn) {
                $this->sortColumn = $defaultSortColumn->getName();
                $this->querySortColumn = $defaultSortColumn->getAttribute('sortField', $this->sortColumn);
                $this->sortDirection = $defaultSortColumn->getAttribute('defaultSortDirection', 'asc');
            } else {
                $this->sortColumn = '';
                $this->querySortColumn = '';
                $this->sortDirection = 'asc';
            }
        } else {
            $candidateColumn = ltrim($requestSort, '-');
            $allowedColumns = $columns
                ->map(static fn(TD $column) => $column->getName())
                ->filter()
                ->toArray();
            $this->sortColumn = in_array($candidateColumn, $allowedColumns, true) ? $candidateColumn : '';
            $sortColumn = $columns->first(fn(TD $column) => $column->getName() === $this->sortColumn);
            $this->querySortColumn = $sortColumn?->getAttribute('sortField', $this->sortColumn) ?? $this->sortColumn;
            $this->sortDirection = str_starts_with($requestSort, '-') ? 'desc' : 'asc';
        }
    }

    public function getExportFilename(): string
    {
        return $this->exportFilename;
    }

    public function getExportData(Repository $repository): array
    {
        $content = $repository->getContent($this->getTarget());
        $allColumns = collect($this->columns());
        $columns = $allColumns->filter(static fn(TD $column) => $column->isVisible());

        $this->resolveSort($columns);

        if ($this->searchQuery) {
            $content = $this->applySearch($content);
        }

        if ($this->sortColumn) {
            $content = $this->applySort($content);
        }

        if ($content instanceof Select || $content instanceof SelectQuery) {
            // The file is built in memory: a cap keeps one export from taking the worker down.
            $rows = collect($content->limit(self::EXPORT_ROW_LIMIT)->fetchAll());
        } else {
            $rows = $this->getCollectionFromContent($content);
        }

        $rows = $this->applyRowCallbacks($rows, $content);

        return [
            'rows' => $rows,
            'columns' => $columns,
        ];
    }

    public function prepareContent(callable $callback): self
    {
        $this->rowCallback = $callback;

        return $this;
    }

    public function dataCallback(callable $callback): self
    {
        $this->dataCallback = $callback;

        return $this;
    }

    /**
     * @param Collection<array-key, mixed> $rows
     * @return Collection<array-key, mixed>
     */
    private function applyRowCallbacks(Collection $rows, mixed $content): Collection
    {
        if ($this->dataCallback !== null) {
            $rows = call_user_func($this->dataCallback, $rows, $content);

            if (!$rows instanceof Collection) {
                $rows = collect(is_iterable($rows) ? $rows : []);
            }
        }

        if ($this->rowCallback !== null && $rows->isNotEmpty()) {
            $rows = $rows->map(fn($row) => call_user_func($this->rowCallback, $row));
        }

        return $rows;
    }

    /** @return int */
    protected function getCurrentPage()
    {
        return max(1, (int) request()->input('page', 1));
    }

    protected function isCompact(): bool
    {
        return $this->compact;
    }

    protected function bordered(): bool
    {
        return false;
    }

    protected function hoverable(): bool
    {
        return false;
    }

    protected function onEachSide(): int
    {
        return 3;
    }

    protected function hasHeader(Collection $columns, Collection $rows): bool
    {
        if ($columns->count() < 2) {
            return false;
        }

        return !empty(request()->query->all()) || $rows->isNotEmpty();
    }

    /**
     * @return iterable<TD>
     */
    abstract protected function columns(): iterable;

    protected function total(): array
    {
        return [];
    }
}
