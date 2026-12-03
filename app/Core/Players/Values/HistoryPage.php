<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/**
 * One page of a provider's timeline. `nextCursor === null` means exhausted.
 * The core k-way merges pages from all providers by `occurredAt`.
 */
final class HistoryPage
{
    /** @param list<HistoryEvent> $events */
    public function __construct(
        public readonly array $events,
        public readonly ?string $nextCursor = null,
    ) {
    }

    public static function empty(): self
    {
        return new self([]);
    }
}
