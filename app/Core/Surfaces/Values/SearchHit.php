<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Values;

/**
 * One ⌘K hit from a module {@see \Flute\Core\Surfaces\Contracts\SearchProvider}.
 */
final class SearchHit
{
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $icon = '',
        public readonly string $category = '',
        public readonly int $relevance = 5,
    ) {
    }
}
