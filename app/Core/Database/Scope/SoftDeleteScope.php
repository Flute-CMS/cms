<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Scope;

use Cycle\ORM\Select\QueryBuilder;
use Cycle\ORM\Select\ScopeInterface;

/**
 * Default read scope for soft-deletable entities: hides rows whose soft-delete field is set.
 * Stores the field name, not the column, so the loader resolves alias.column for the root query and eager relations.
 *
 * Instances are written into the compiled schema; __set_state() rehydrates them.
 */
final class SoftDeleteScope implements ScopeInterface
{
    public function __construct(
        private string $field = 'deletedAt',
    ) {
    }

    public function apply(QueryBuilder $query): void
    {
        $query->where($this->field, '=', null);
    }

    public function getField(): string
    {
        return $this->field;
    }

    /**
     * @param array{field?: string} $state
     */
    public static function __set_state(array $state): self
    {
        return new self($state['field'] ?? 'deletedAt');
    }
}
