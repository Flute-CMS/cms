<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use DateTimeImmutable;

/**
 * A staff metric that holds both server work and work bound to no server (a punishment over every server, a case
 * reported from the site). With a report per server, {@see values()} given a server list counts only the work bound to
 * those servers, and {@see siteWideValues()} the rest, once, in the period over every server.
 */
interface SplitSiteWideMetric extends StaffMetric
{
    /**
     * The work of these accounts for `[$from, $to)` bound to no server.
     *
     * @param list<int> $userIds
     * @return array<int, int>|null account id => value (an account left out has 0); null = no data for the interval
     */
    public function siteWideValues(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to): ?array;
}
