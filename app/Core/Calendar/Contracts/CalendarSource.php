<?php

declare(strict_types = 1);

namespace Flute\Core\Calendar\Contracts;

use DateTimeImmutable;
use Flute\Core\Calendar\CalendarEvent;

/**
 * Dated things of one kind (wipes, tournaments, season borders) for the project
 * calendar. Registered with {@see \Flute\Core\Surfaces\Attributes\CalendarSource}
 * or `SurfaceRegistry->add(SurfaceKeys::CALENDAR_SOURCE, …)`.
 */
interface CalendarSource
{
    /** Stable id: the filter value and the namespace of event ids. */
    public function key(): string;

    /** Translation key of the source's name. */
    public function label(): string;

    /**
     * Events starting within [$from, $to). Public ones only and the same for every
     * visitor: the answer is cached and shown on cached pages.
     *
     * @return list<CalendarEvent>
     */
    public function events(DateTimeImmutable $from, DateTimeImmutable $to): array;
}
