<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Core\Calendar\Contracts\CalendarSource;
use RuntimeException;

final class Q3bCalendarSource implements CalendarSource
{
    public int $calls = 0;

    /** @param ?list<CalendarEvent> $events null = the source is down */
    public function __construct(
        private readonly string $key,
        private readonly ?array $events,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'q3b.' . $this->key;
    }

    public function events(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $this->calls++;

        return $this->events ?? throw new RuntimeException('source down');
    }
}
