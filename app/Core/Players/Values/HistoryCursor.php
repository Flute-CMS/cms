<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/**
 * Pagination request: `cursor` is opaque (from a previous HistoryPage); range scans are rejected on purpose.
 */
final class HistoryCursor
{
    public function __construct(
        public readonly ?string $cursor = null,
        public readonly int $limit = 20,
    ) {
    }
}
