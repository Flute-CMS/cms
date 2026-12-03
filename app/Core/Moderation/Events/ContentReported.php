<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

/** Dispatched after a new report is stored; a repeated report of the same person fires nothing. */
final class ContentReported
{
    public const NAME = 'flute.moderation.reported';

    public function __construct(
        public readonly int $reportId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly int $reporterId,
        public readonly string $reasonCode,
    ) {
    }
}
