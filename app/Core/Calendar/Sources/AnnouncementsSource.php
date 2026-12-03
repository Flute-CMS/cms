<?php

declare(strict_types = 1);

namespace Flute\Core\Calendar\Sources;

use DateTimeImmutable;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Core\Calendar\Contracts\CalendarSource;
use Flute\Core\Database\Entities\Announcement;

/**
 * Published announcements that count down to a date and are shown to everyone.
 */
final class AnnouncementsSource implements CalendarSource
{
    public const KEY = 'announcements';

    private const LIMIT = 100;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'announcements.calendar_source';
    }

    public function events(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = Announcement::query()
            ->where('status', 'published')
            ->where('audience', 'all')
            ->where('countdownAt', '>=', $from)
            ->where('countdownAt', '<', $to)
            ->orderBy('countdownAt')
            ->limit(self::LIMIT)
            ->fetchAll();

        $events = [];
        foreach ($rows as $row) {
            $title = trim(strip_tags(transValue($row->title ?? '') ?: transValue($row->text)));
            if ($title === '' || $row->countdownAt === null) {
                continue;
            }

            $events[] = new CalendarEvent(
                id: (string) $row->id,
                title: mb_substr($title, 0, 200),
                startsAt: $row->countdownAt,
                kind: 'announcement',
                url: $row->buttonUrl,
                image: $row->image === null || preg_match('#^(https?:)?/#i', $row->image) === 1
                    ? $row->image
                    : '/' . $row->image,
            );
        }

        return $events;
    }
}
