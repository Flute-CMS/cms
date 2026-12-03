<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Contracts;

use Flute\Core\Players\Actor;
use Flute\Core\Surfaces\Values\SearchHit;

/**
 * ⌘K result source, one per searchable domain; providers get the Actor and must not return rows it may not see.
 * Register implementations with #[\Flute\Core\Surfaces\Attributes\SearchProvider].
 */
interface SearchProvider
{
    /**
     * Result group key (translatable label is resolved by the palette).
     */
    public function type(): string;

    /** @return list<SearchHit> */
    public function search(string $query, Actor $actor): array;
}
