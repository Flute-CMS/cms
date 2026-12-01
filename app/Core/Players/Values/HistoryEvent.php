<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

use DateTimeImmutable;

final class HistoryEvent
{
    public function __construct(
        public readonly string $id,
        public readonly string $source,
        public readonly string $title,
        public readonly DateTimeImmutable $occurredAt,
        public readonly string $description = '',
        public readonly string $icon = '',
        public readonly string $tone = Badge::TONE_NEUTRAL,
        public readonly array $meta = [],
    ) {
    }
}
