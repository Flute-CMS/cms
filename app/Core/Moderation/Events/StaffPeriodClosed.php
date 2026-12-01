<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

/** A period was closed: numbers fixed, bonuses given, warnings recorded. Fired after the commit. */
final class StaffPeriodClosed
{
    public const NAME = 'staff_kpi.period.closed';

    public function __construct(
        public readonly int $periodId,
        public readonly string $startsOn,
        public readonly string $endsOn,
        public readonly int $serverId,
        public readonly int $rows,
        public readonly int $normMet,
        public readonly float $rewardsTotal,
        public readonly int $warns,
        public readonly int $closedBy,
    ) {
    }

    /** @return array<string, int|float|string> the outgoing webhook: totals only, nobody's row */
    public function payload(): array
    {
        return get_object_vars($this);
    }
}
