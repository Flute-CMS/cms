<?php

declare(strict_types = 1);

namespace Flute\Core\Journal\Values;

/**
 * One page of a source's entries plus the total count, for page numbers instead of infinite scroll.
 */
final class JournalPage
{
    /** @param list<JournalEntry> $entries */
    public function __construct(
        public readonly array $entries,
        public readonly int $total = 0,
    ) {
    }

    public static function empty(): self
    {
        return new self([], 0);
    }
}
