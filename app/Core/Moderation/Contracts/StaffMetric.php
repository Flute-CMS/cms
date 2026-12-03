<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use DateTimeImmutable;

/**
 * One number of a staff member's work over a period (decisions made, time on servers, a median reaction),
 * declared by whoever keeps the records it is counted from. Staff numbers, norms and periods read it.
 */
interface StaffMetric
{
    public const COUNT = 'count';
    public const SECONDS = 'seconds';

    /** `<area>.<name>`, unique among all staff metrics. */
    public function key(): string;

    /** Translated, for the norm editor and the columns of a period. */
    public function label(): string;

    /** {@see COUNT} (a count: may be a share's numerator or denominator) or {@see SECONDS}. */
    public function unit(): string;

    /**
     * The values of these staff accounts for `[$from, $to)`, in one read for all of them.
     *
     * @param list<int> $userIds
     * @param list<int>|null $serverIds null = every server; a metric not kept per server ignores it; a
     *                                  {@see SplitSiteWideMetric} given a list counts only the work bound to those servers
     * @return array<int, int>|null account id => value (an account left out has 0); null = no data for the interval
     */
    public function values(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to, ?array $serverIds): ?array;
}
