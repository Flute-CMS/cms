<?php

declare(strict_types = 1);

namespace Flute\Core\Journal\Values;

use DateTimeImmutable;

/**
 * Set scopedToActorId for viewers lacking admin.journal.view_all: each source MUST hard-filter to that actor inside its query, never in the view.
 * Sources without an actor (crash or log files) return an empty page when scoped.
 */
final class JournalQuery
{
    /**
     * @param array<string, string> $filters source-specific toolbar filters
     *                                       (eg. audit's `entity`); a source
     *                                       ignores keys it does not know.
     */
    public function __construct(
        public readonly ?string $source = null,
        public readonly ?int $actorId = null,
        public readonly ?string $search = null,
        public readonly ?DateTimeImmutable $dateFrom = null,
        public readonly ?DateTimeImmutable $dateTo = null,
        public readonly int $page = 1,
        public readonly int $perPage = 30,
        public readonly ?int $scopedToActorId = null,
        public readonly array $filters = [],
    ) {
    }

    public function filter(string $key): string
    {
        return trim((string) ( $this->filters[$key] ?? '' ));
    }

    public function offset(): int
    {
        return max(0, ( $this->page - 1 ) * $this->perPage);
    }

    public function withScope(?int $actorId): self
    {
        return new self(
            $this->source,
            $this->actorId,
            $this->search,
            $this->dateFrom,
            $this->dateTo,
            $this->page,
            $this->perPage,
            $actorId,
            $this->filters,
        );
    }
}
