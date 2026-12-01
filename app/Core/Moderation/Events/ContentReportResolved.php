<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

/** Dispatched once per object after every open report on it was closed with one decision. */
final class ContentReportResolved
{
    public const NAME = 'flute.moderation.report_resolved';

    /** @param string $status `resolved` (the report was right) or `rejected` */
    public function __construct(
        public readonly int $reportId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly ?int $ownerId,
        public readonly string $status,
        public readonly ?int $moderatorId,
    ) {
    }
}
