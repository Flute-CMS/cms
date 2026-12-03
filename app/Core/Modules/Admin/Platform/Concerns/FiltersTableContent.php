<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Cycle\Database\Query\SelectQuery;
use Cycle\ORM\Select;
use Flute\Admin\Platform\Fields\TD;
use Flute\Admin\Platform\Repository;
use Illuminate\Support\Collection;

/**
 * Search and sort for the Table layout, applied before pagination.
 */
trait FiltersTableContent
{
    /** @var bool */
    protected $searchable = false;

    /** @var string */
    protected $searchQuery = '';

    /** @var array<string> */
    protected $searchableColumns = [];

    /** @param array<string>|null $columns */
    public function searchable(?array $columns = null): self
    {
        if ($columns) {
            $this->searchableColumns = $columns;
        }

        $searchQuery = request()->input('table-search', '');
        $this->searchQuery = is_string($searchQuery) ? $searchQuery : '';
        $this->searchable = true;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * @param array<string> $columns
     * @return $this
     */
    public function setSearchableColumns(array $columns): self
    {
        $this->searchableColumns = $columns;

        return $this;
    }

    /**
     * @param mixed $content
     * @return mixed
     */
    protected function applySearch($content)
    {
        if (!$this->searchQuery) {
            return $content;
        }

        $columns = $this->getSearchableColumns();

        if ($content instanceof Select || $content instanceof SelectQuery) {
            return $this->applySearchToSelect($content, $columns);
        }

        if ($content instanceof Repository) {
            $collection = collect($content->toArray());
        } elseif (is_array($content)) {
            $collection = collect($content);
        } elseif ($content instanceof Collection) {
            $collection = $content;
        } else {
            return $content;
        }

        return $this->applySearchToCollection($collection, $columns);
    }

    protected function getSearchableColumns(): array
    {
        if ($this->searchableColumns) {
            return $this->searchableColumns;
        }

        return collect($this->columns())
            ->filter(static fn(TD $TD) => $TD->isSearchable())
            ->flatMap(static function (TD $TD) {
                $searchFields = $TD->getAttribute('searchFields', []);

                return !empty($searchFields) && is_array($searchFields) ? $searchFields : [$TD->getName()];
            })
            ->filter()
            ->toArray();
    }

    protected function applySearchToSelect(Select|SelectQuery $select, array $columns): Select|SelectQuery
    {
        $searchQuery = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->searchQuery);

        $select->andWhere(static function ($query) use ($columns, $searchQuery) {
            foreach ($columns as $column) {
                $query->orWhere($column, 'LIKE', '%' . $searchQuery . '%');
            }
        });

        return $select;
    }

    protected function applySearchToCollection(Collection $collection, array $columns): Collection
    {
        $searchQuery = $this->searchQuery;

        return $collection->filter(static function ($item) use ($columns, $searchQuery) {
            foreach ($columns as $column) {
                $value = data_get($item, $column);

                if (is_scalar($value) && stripos((string) $value, $searchQuery) !== false) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * @param mixed $content
     */
    protected function getCollectionFromContent($content): Collection
    {
        if (is_array($content)) {
            return collect($content);
        }

        if ($content instanceof Repository) {
            return collect($content->toArray());
        }

        if ($content instanceof Collection) {
            return $content;
        }

        return collect();
    }

    /**
     * @param mixed $content
     * @return mixed
     */
    protected function applySort($content)
    {
        if (!$this->sortColumn) {
            return $content;
        }

        if ($content instanceof Select || $content instanceof SelectQuery) {
            return $this->applySortToSelect($content);
        }

        return $this->applySortToCollection($this->getCollectionFromContent($content));
    }

    protected function applySortToSelect(Select|SelectQuery $select): Select|SelectQuery
    {
        $direction = $this->sortDirection === 'desc' ? 'DESC' : 'ASC';

        return $select->orderBy($this->querySortColumn ?: $this->sortColumn, $direction);
    }

    protected function applySortToCollection(Collection $collection): Collection
    {
        return $collection->sortBy($this->sortColumn, SORT_REGULAR, $this->sortDirection === 'desc');
    }
}
