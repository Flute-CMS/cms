<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

final class LoadedRecords
{
    /**
     * Forgets the loaded records of these classes after a raw write to their tables. Emptying the whole heap
     * instead would detach the viewer, and the next save pointing at them would insert them again.
     *
     * @param class-string ...$classes
     */
    public static function evict(string ...$classes): void
    {
        $heap = orm()->getHeap();
        if (!$heap instanceof \IteratorAggregate) {
            return;
        }

        // Collected first: detaching moves the iterator's storage under it.
        $stale = [];
        foreach ($heap as $entity) {
            foreach ($classes as $class) {
                if ($entity instanceof $class) {
                    $stale[] = $entity;
                }
            }
        }
        array_map($heap->detach(...), $stale);
    }
}
