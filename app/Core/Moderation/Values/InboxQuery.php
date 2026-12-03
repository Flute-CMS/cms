<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

use Flute\Core\Players\Actor;

final class InboxQuery
{
    /**
     * @param array<string, string> $filters only keys the source declared, only values it offers
     * @param list<string> $exclude ids to leave out of the page and its total; a source may ignore it
     */
    public function __construct(
        public readonly Actor $actor,
        public readonly string $source = '',
        public readonly array $filters = [],
        public readonly string $search = '',
        public readonly int $page = 1,
        public readonly int $perPage = 20,
        public readonly array $exclude = [],
    ) {
    }

    public function filter(string $key): ?string
    {
        return $this->filters[$key] ?? null;
    }

    public function offset(): int
    {
        return max(0, ( $this->page - 1 ) * $this->perPage);
    }

    /** @param array<string, string> $filters */
    public function withFilters(array $filters): self
    {
        return new self(
            $this->actor,
            $this->source,
            $filters,
            $this->search,
            $this->page,
            $this->perPage,
            $this->exclude,
        );
    }
}
