<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Scope;

use Cycle\ActiveRecord\Facade;
use Cycle\ActiveRecord\Query\ActiveQuery;
use Cycle\ORM\Select\ScopeInterface;

/**
 * Default soft-delete read scope for an ActiveRecord entity.
 * Cycle does not mount the source scope on the root query, so query() applies it explicitly.
 */
trait SoftDeletes
{
    /**
     * @return ActiveQuery<static>
     */
    public static function query(): ActiveQuery
    {
        /** @var ActiveQuery<static> $query */
        $query = new ActiveQuery(static::class);

        $scope = static::softDeleteScope();
        if ($scope !== null) {
            $query->scope($scope);
        }

        return $query;
    }

    /**
     * Query INCLUDING soft-deleted rows (no soft-delete scope applied).
     *
     * @return ActiveQuery<static>
     */
    public static function withTrashed(): ActiveQuery
    {
        /** @var ActiveQuery<static> $query */
        $query = new ActiveQuery(static::class);
        // Explicitly clear any scope so deleted rows are visible.
        $query->scope(null);

        return $query;
    }

    /**
     * Query for ONLY soft-deleted rows.
     *
     * @return ActiveQuery<static>
     */
    public static function onlyTrashed(): ActiveQuery
    {
        $field = static::softDeleteField();

        /** @var ActiveQuery<static> $query */
        $query = new ActiveQuery(static::class);
        $query->scope(null)->where($field, '!=', null);

        return $query;
    }

    protected static function softDeleteScope(): ?ScopeInterface
    {
        return Facade::getOrm()->getSource(static::class)->getScope();
    }

    protected static function softDeleteField(): string
    {
        $scope = static::softDeleteScope();

        return $scope instanceof SoftDeleteScope ? $scope->getField() : 'deletedAt';
    }
}
