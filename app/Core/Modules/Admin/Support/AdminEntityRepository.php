<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Cycle\ActiveRecord\ActiveRecord;

/**
 * Injectable wrapper over the static ActiveRecord entry points; forwards with the same semantics.
 */
class AdminEntityRepository
{
    /**
     * @template T of ActiveRecord
     * @param class-string<T> $entityClass
     * @return T|null
     */
    public function find(string $entityClass, mixed $id): ?ActiveRecord
    {
        return $entityClass::findByPK($id);
    }

    /**
     * @template T of ActiveRecord
     * @param class-string<T> $entityClass
     * @return list<T>
     */
    public function all(string $entityClass): array
    {
        return iterator_to_array($entityClass::findAll(), false);
    }

    public function save(ActiveRecord $entity): void
    {
        $entity->saveOrFail();
    }

    public function delete(ActiveRecord $entity): void
    {
        $entity->delete();
    }
}
