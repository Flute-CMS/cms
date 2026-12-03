<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Calendar\Calendar;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/**
 * The nearest dated things of the project (wipes, tournaments, sale ends) from
 * every registered calendar source, soonest first.
 */
final class CalendarSection extends Section
{
    public static function key(): string
    {
        return 'calendar';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.calendar.label',
            icon: 'sl.linear.calendar-minimalistic',
            category: 'game',
            dataPolicy: new DataPolicy(ttl: 60, cacheEmpty: false, failSoft: true),
        );
    }

    public static function starter(): array
    {
        return ['title' => self::starterText('calendar.title')];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->max(80)->default('Upcoming events'),
            Field::textarea('subtitle')->max(200),
            Field::number('limit')->range(1, 20)->default('6')->label('sections.catalog.calendar.limit'),
            Field::number('days')->range(1, 90)->default('30')->label('sections.catalog.calendar.days'),
            Field::select('layout')
                ->options([
                    'list' => 'sections.catalog.calendar.layouts.list',
                    'month' => 'sections.catalog.calendar.layouts.month',
                ])
                ->default('list')
                ->label('sections.catalog.calendar.layout'),
            Field::toggle('show_past')->default('')->label('sections.catalog.calendar.show_past'),
            Field::repeater('sources')
                ->item('sections.studio.rows.source')
                ->max(12)
                ->label('sections.catalog.calendar.sources')
                ->fields([
                    Field::select('source')->options(self::sourceOptions()),
                ]),
        ];
    }

    /** @return array<string, string> the calendar's sources (all of them when the owner picks none) */
    private static function sourceOptions(): array
    {
        try {
            return app(Calendar::class)->sources();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    public static function view(): string
    {
        return 'sections::sections.calendar';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        $limit = max(1, min(20, (int) ( $settings['limit'] ?? 6 )));
        $days = max(1, min(90, (int) ( $settings['days'] ?? 30 )));
        $month = ( $settings['layout'] ?? 'list' ) === 'month';
        $past = !empty($settings['show_past']);
        $sources = array_values(array_filter(array_map(
            static fn($row): string => is_array($row) && is_string($row['source'] ?? null) ? $row['source'] : '',
            is_array($settings['sources'] ?? null) ? $settings['sources'] : [],
        )));

        // Whole minutes: the calendar caches a window by its bounds.
        $now = new DateTimeImmutable(date('Y-m-d H:i:00'));
        $calendar = app(Calendar::class);

        // A month view holds the whole month; a list looks a month back, so what has started and still runs stays.
        [$from, $to] = $month
            ? [
                $now->modify('first day of this month')->setTime(0, 0),
                $now->modify('first day of next month')->setTime(0, 0),
            ]
            : [$now->modify('-30 days'), $now->modify("+{$days} days")];
        $events = array_values(array_filter(
            $calendar->between($from, $to, $sources === [] ? null : $sources),
            static fn(CalendarEvent $event): bool => $past || ( $event->endsAt ?? $event->startsAt ) >= $now,
        ));
        if (!$month) {
            $events = array_slice($events, 0, $limit);
        }

        if ($events === [] && !$month) {
            return [];
        }

        $labels = $calendar->sources();
        $servers = $this->serverNames($events);

        return [
            'month' => $month ? $from->format('Y-m') : null,
            'events' => array_map(static fn(CalendarEvent $event): array => [
                'title' => $event->title,
                'starts_at' => $event->startsAt->format(DATE_ATOM),
                'ended' => ( $event->endsAt ?? $event->startsAt ) < $now,
                'running' => $event->startsAt < $now && ( $event->endsAt ?? $event->startsAt ) >= $now,
                'url' => $event->url,
                'source' => $labels[$event->source] ?? '',
                'server' => $servers[$event->serverId ?? ''] ?? '',
            ], $events),
        ];
    }

    /**
     * @param list<CalendarEvent> $events
     * @return array<int, string>
     */
    private function serverNames(array $events): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn(CalendarEvent $event): ?int => $event->serverId,
            $events,
        ))));
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach (Server::query()->where('id', 'IN', new Parameter($ids))->fetchAll() as $server) {
            $names[(int) $server->id] = (string) $server->name;
        }

        return $names;
    }
}
