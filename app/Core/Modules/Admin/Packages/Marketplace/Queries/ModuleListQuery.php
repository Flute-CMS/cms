<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Queries;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\UI\Table\TableState;

/**
 * Read model for the marketplace storefront table. Search, filter, sort and paging run in memory over the catalogue array.
 */
final class ModuleListQuery
{
    /** Sort allow-list: public column key => row key. */
    private const SORT = [
        'name' => 'name',
        'downloads' => 'downloads',
        'version' => 'version',
    ];

    private MarketplaceCatalog $catalog;

    public function __construct(?MarketplaceCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? new MarketplaceCatalog();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $rows = $this->catalog->all();
        $rows = $this->applySearch($rows, $state->search());
        $rows = $this->applyFilters($rows, $state->filters());
        $rows = $state->sort() !== null
            ? $this->applySort($rows, $state->sort(), $state->direction())
            : $this->applyOrder($rows, (string) ( $state->filters()['sort'] ?? '' ));

        $total = count($rows);

        $page = array_slice($rows, $state->offset(), $state->perPage());

        return ['rows' => array_values($page), 'total' => $total];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function applySearch(array $rows, string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return $rows;
        }

        $needle = mb_strtolower($query);

        return array_values(array_filter($rows, static function (array $row) use ($needle): bool {
            foreach (['name', 'slug', 'author', 'description'] as $field) {
                if (str_contains(mb_strtolower((string) ( $row[$field] ?? '' )), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>        $filters
     * @return list<array<string, mixed>>
     */
    private function applyFilters(array $rows, array $filters): array
    {
        $status = (string) ( $filters['status'] ?? '' );
        if ($status !== '') {
            $rows = array_filter($rows, static fn(array $row) => match ($status) {
                'installed' => !empty($row['isInstalled']),
                'not_installed' => empty($row['isInstalled']),
                'updates' => !empty($row['needsUpdate']),
                default => true,
            });
        }

        $price = (string) ( $filters['price'] ?? '' );
        if ($price === 'free') {
            $rows = array_filter($rows, static fn(array $row): bool => empty($row['isPaid']));
        } elseif ($price === 'paid') {
            $rows = array_filter($rows, static fn(array $row): bool => !empty($row['isPaid']));
        }

        $category = (string) ( $filters['category'] ?? '' );
        if ($category !== '') {
            $rows = array_filter(
                $rows,
                static fn(array $row): bool => (string) ( $row['category'] ?? '' ) === $category,
            );
        }

        return array_values($rows);
    }

    /**
     * Every mode keeps update-available modules pinned to the top: the one thing an operator must act on.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function applyOrder(array $rows, string $mode): array
    {
        usort($rows, static function (array $a, array $b) use ($mode): int {
            $byUpdate = (int) !empty($b['needsUpdate']) <=> (int) !empty($a['needsUpdate']);
            if ($byUpdate !== 0) {
                return $byUpdate;
            }

            $primary = match ($mode) {
                'name' => 0,
                'free' => (int) !empty($a['isPaid']) <=> (int) !empty($b['isPaid']),
                'installed' => (int) !empty($b['isInstalled']) <=> (int) !empty($a['isInstalled']),
                default => (int) ( $b['downloads'] ?? 0 ) <=> (int) ( $a['downloads'] ?? 0 ),
            };

            return $primary !== 0 ? $primary : strcasecmp((string) ( $a['name'] ?? '' ), (string) ( $b['name'] ?? '' ));
        });

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function applySort(array $rows, ?string $sort, string $direction): array
    {
        $key = $sort !== null ? self::SORT[$sort] ?? null : null;
        if ($key === null) {
            return $rows;
        }

        $factor = strtolower($direction) === 'asc' ? 1 : -1;

        usort($rows, static function (array $a, array $b) use ($key, $factor): int {
            $left = $a[$key] ?? '';
            $right = $b[$key] ?? '';

            if (is_numeric($left) && is_numeric($right)) {
                return ( $left <=> $right ) * $factor;
            }

            return strcasecmp((string) $left, (string) $right) * $factor;
        });

        return $rows;
    }
}
