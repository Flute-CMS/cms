<?php

declare(strict_types = 1);

namespace Flute\Core\Journal\Values;

use DateTimeImmutable;

/**
 * One row of the admin Journal, normalized from any source so the core renders them in one table.
 */
final class JournalEntry
{
    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $id,
        public readonly string $source,
        public readonly string $action,
        public readonly DateTimeImmutable $occurredAt,
        public readonly ?string $actorName = null,
        public readonly ?int $actorId = null,
        public readonly ?string $module = null,
        public readonly ?string $target = null,
        public readonly ?string $description = null,
        public readonly string $tone = 'muted',
        public readonly ?string $ip = null,
        public readonly array $meta = [],
        public readonly ?string $actorAvatar = null,
        public readonly ?string $actorLogin = null,
        /** Where the row leads — the object the action touched, when resolvable. */
        public readonly ?string $url = null,
    ) {
    }
}
