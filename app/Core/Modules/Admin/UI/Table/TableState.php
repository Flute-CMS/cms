<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

/**
 * Parsed, validated table UI state from the request query. Parameters are namespaced per table (e.g. `users_page`); sort columns must be in the allow-list.
 */
final class TableState
{
    private const DEFAULT_PER_PAGE = 25;
    private const MAX_PER_PAGE = 200;
    private const MAX_SEARCH_LENGTH = 200;
    private const MAX_FILTER_VALUE_LENGTH = 255;

    /**
     * @param array<string, scalar> $filters
     */
    private function __construct(
        private string $namespace,
        private int $page,
        private int $perPage,
        private ?string $sort,
        private string $direction,
        private string $search,
        private array $filters,
    ) {
    }

    /**
     * @param array<string, mixed> $query        request query/input
     * @param string[]             $sortable     allow-list of sortable columns
     * @param string[]             $filterKeys   allow-list of filter keys
     */
    public static function fromQuery(
        array $query,
        string $namespace = '',
        array $sortable = [],
        array $filterKeys = [],
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
    ): self {
        $prefix = $namespace === '' ? '' : $namespace . '_';

        $page = (int) ( $query[$prefix . 'page'] ?? 1 );
        $page = max(1, $page);

        $perPage = (int) ( $query[$prefix . 'per_page'] ?? $defaultPerPage );
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));

        $sort = $query[$prefix . 'sort'] ?? null;
        $sort = is_string($sort) && in_array($sort, $sortable, true) ? $sort : null;

        $direction = strtolower((string) ( $query[$prefix . 'dir'] ?? 'asc' ));
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $rawSearch = $query[$prefix . 'q'] ?? '';
        $search = is_scalar($rawSearch) ? self::sanitizeSearch((string) $rawSearch) : '';

        $filters = [];
        $rawFilters = $query[$prefix . 'filters'] ?? [];
        if (is_array($rawFilters)) {
            foreach ($filterKeys as $key) {
                if (isset($rawFilters[$key]) && is_scalar($rawFilters[$key])) {
                    $value = $rawFilters[$key];
                    $filters[$key] = is_string($value) ? self::sanitizeFilterValue($value) : $value;
                }
            }
        }

        return new self($namespace, $page, $perPage, $sort, $direction, $search, $filters);
    }

    /**
     * Free-text search guard: drop control chars (NUL/CR/LF/tab), collapse
     * runs of whitespace, trim, and cap length so an unbounded or log-injecting
     * `q` can never reach the query layer.
     */
    private static function sanitizeSearch(string $value): string
    {
        $value = trim(str_replace(["\0", "\r", "\n", "\t"], ' ', $value));
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return mb_substr($value, 0, self::MAX_SEARCH_LENGTH, 'UTF-8');
    }

    /**
     * Trims and caps length; non-string scalars (int/float/bool) keep their native type so numeric filter comparisons are unaffected.
     */
    private static function sanitizeFilterValue(string $value): string
    {
        return mb_substr(trim($value), 0, self::MAX_FILTER_VALUE_LENGTH, 'UTF-8');
    }

    public function page(): int
    {
        return $this->page;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function offset(): int
    {
        return ( $this->page - 1 ) * $this->perPage;
    }

    public function sort(): ?string
    {
        return $this->sort;
    }

    public function direction(): string
    {
        return $this->direction;
    }

    public function search(): string
    {
        return $this->search;
    }

    public function hasSearch(): bool
    {
        return $this->search !== '';
    }

    /**
     * The rows whose listed cells contain the search text, for a list short enough to be held whole.
     *
     * @template T of array<string, mixed>
     *
     * @param list<T> $rows
     * @param list<string> $keys
     *
     * @return list<T>
     */
    public function matching(array $rows, array $keys): array
    {
        $needle = mb_strtolower(trim($this->search));
        if ($needle === '') {
            return $rows;
        }

        return array_values(array_filter($rows, static function (array $row) use ($needle, $keys): bool {
            foreach ($keys as $key) {
                $cell = $row[$key] ?? '';
                if (is_scalar($cell) && str_contains(mb_strtolower((string) $cell), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @return array<string, scalar>
     */
    public function filters(): array
    {
        return $this->filters;
    }

    /**
     * Serialize back to a namespaced query array (omitting defaults/empties),
     * with optional overrides for building links (e.g. ['page' => 2]).
     *
     * @param array<string, mixed> $overrides un-prefixed keys to override
     * @return array<string, mixed>
     */
    public function toQuery(array $overrides = []): array
    {
        $prefix = $this->namespace === '' ? '' : $this->namespace . '_';

        $state = [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'sort' => $this->sort,
            'dir' => $this->direction,
            'q' => $this->search,
            'filters' => $this->filters,
        ];

        $state = array_merge($state, $overrides);

        $out = [];
        foreach ($state as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if ($key === 'page' && $value === 1) {
                continue;
            }
            $out[$prefix . $key] = $value;
        }

        return $out;
    }
}
