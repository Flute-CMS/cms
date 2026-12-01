<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Queries;

use Cycle\ORM\Select;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Read model for the API keys list. Only the stored hash reaches the masked cell, never a plaintext value.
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

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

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
            'key' => $key->key,
            'masked' => $this->mask((string) $key->key),
            'permissions' => count($key->permissions),
            'scopes' => count($key->scopes ?? []),
            'isActive' => $key->isActive,
            'lastUsedAt' => isset($key->lastUsedAt) ? $key->lastUsedAt->format($format) : '',
            'createdAt' => isset($key->createdAt) ? $key->createdAt->format($format) : '',
        ];
    }

    /**
     * Head/tail stub of the stored hash: enough to tell keys apart, useless to someone looking over a shoulder.
     */
    private function mask(string $key): string
    {
        if ($key === '') {
            return '';
        }

        return strlen($key) <= 12 ? str_repeat('•', strlen($key)) : substr($key, 0, 6) . '••••' . substr($key, -4);
    }
}
