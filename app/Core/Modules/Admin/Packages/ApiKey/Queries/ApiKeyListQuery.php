<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Queries;

use Cycle\ORM\Select;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyScopes;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Read model for the API keys list. The masked cell shows the stored tail of the plaintext, never the key.
 */
final class ApiKeyListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'name' => 'name',
        'createdAt' => 'createdAt',
        'lastUsedAt' => 'lastUsedAt',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        // The toolbar order picks the sort; an explicit ?sort= still wins.
        [$field, $dir] = $state->sort() !== null
            ? [self::SORT[$state->sort()] ?? 'createdAt', $state->direction() === 'asc' ? 'ASC' : 'DESC']
            : match ((string) ( $state->filters()['order'] ?? '' )) {
                'used' => ['lastUsedAt', 'DESC'],
                'name' => ['name', 'ASC'],
                default => ['createdAt', 'DESC'],
            };

        $keys = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $rows = [];
        foreach ($keys as $key) {
            $rows[] = $this->toRow($key);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return Select<ApiKey> */
    private function build(TableState $state): Select
    {
        $select = rep(ApiKey::class)->select()->load('permissions');

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where('name', 'like', $like);
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(ApiKey $key): array
    {
        $format = default_date_format();

        return [
            'id' => $key->id,
            'name' => $key->name,
            'masked' => $this->mask($key->hint),
            'permissions' => count($key->permissions),
            'scopes' => count($key->scopes ?? []),
            'access' => ( $key->scopes ?? [] ) === [] ? 'none' : ApiKeyScopes::presetFor($key),
            'isActive' => $key->isActive,
            'lastUsedAt' => isset($key->lastUsedAt) ? $key->lastUsedAt->format($format) : '',
            'createdAt' => isset($key->createdAt) ? $key->createdAt->format($format) : '',
        ];
    }

    /** A key minted before its tail was kept shows dots only: a tail of the hash would not match the key a script holds. */
    private function mask(?string $hint): string
    {
        return $hint === null || $hint === '' ? '••••••••' : '••••' . $hint;
    }
}
