<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Query;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractEntityResource;

/**
 * Turns list query params into a paginated read of an entity resource.
 * Filter and sort columns are intersected with the resource's allow-lists; unknown keys are dropped.
 */
final class ResourceQuery
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 100;

    private const MAX_PAGE = 1_000_000;

    /**
     * @param array<string, mixed> $params raw query string params
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int}}
     */
    public function run(AbstractEntityResource $resource, array $params): array
    {
        $page = max(1, (int) ( $params['page'] ?? 1 ));
        if ($page > self::MAX_PAGE) {
            throw ApiException::validationFailed(['page' => ['Must be at most ' . self::MAX_PAGE . '.']]);
        }
        if (!is_string($params['sort'] ?? '')) {
            throw ApiException::validationFailed(['sort' => ['Must be a string.']]);
        }
        $perPage = (int) ( $params['per_page'] ?? self::DEFAULT_PER_PAGE );
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));

        $select = $resource->select();

        $this->applyFilters($select, $resource, $params);
        $this->applySort($select, $resource, $params);

        $total = ( clone $select )->count();

        $rows = $select
            ->limit($perPage)
            ->offset(( $page - 1 ) * $perPage)
            ->fetchAll();

        $data = [];
        foreach ($rows as $entity) {
            $data[] = $resource->serialize($entity);
        }

        return [
            'data' => $data,
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ];
    }

    /**
     * @param mixed $select Cycle Select
     * @param array<string, mixed> $params
     */
    private function applyFilters($select, AbstractEntityResource $resource, array $params): void
    {
        $allowed = $resource->filters();
        $filters = $params['filter'] ?? null;

        if ($allowed === [] || !is_array($filters)) {
            return;
        }

        foreach ($filters as $column => $value) {
            $column = (string) $column;

            if (!in_array($column, $allowed, true) || !is_scalar($value)) {
                continue;
            }

            $select->where($column, $value);
        }
    }

    /**
     * @param mixed $select Cycle Select
     * @param array<string, mixed> $params
     */
    private function applySort($select, AbstractEntityResource $resource, array $params): void
    {
        [$column, $direction] = self::sortOf((string) ( $params['sort'] ?? '' ));

        if (!in_array($column, $resource->sorts(), true)) {
            // A resource's default may carry its own direction (`-startedAt`); a plain one keeps the asked one.
            [$column, $own] = self::sortOf($resource->defaultSort());
            $direction = $own === 'DESC' ? $own : $direction;
        }

        $select->orderBy($column, $direction);
    }

    /** @return array{string, 'ASC'|'DESC'} */
    private static function sortOf(string $sort): array
    {
        return str_starts_with($sort, '-') ? [substr($sort, 1), 'DESC'] : [$sort, 'ASC'];
    }
}
