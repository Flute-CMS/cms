<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Calendar\Calendar;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Core\Calendar\Sources\AnnouncementsSource;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CalendarTest extends IntegrationTestCase
{
    private Q3bCalendarSource $wipes;

    /** @var list<int> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();
        Calendar::invalidate();

        $this->wipes = new Q3bCalendarSource('q3b_wipes', [
            new CalendarEvent(
                '2',
                'Second wipe',
                new DateTimeImmutable('2031-03-10 18:00'),
                url: 'javascript:alert(1)',
            ),
            new CalendarEvent(
                '1',
                'First wipe',
                new DateTimeImmutable('2031-03-03 18:00'),
                kind: 'wipe',
                serverId: 4,
                url: '/wipes/1',
            ),
            new CalendarEvent('1', 'Duplicate id', new DateTimeImmutable('2031-03-04 18:00')),
            new CalendarEvent('9', 'Outside the window', new DateTimeImmutable('2031-05-01 18:00')),
        ]);
        $registry = app(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::CALENDAR_SOURCE, $this->wipes);
        $registry->add(SurfaceKeys::CALENDAR_SOURCE, new Q3bCalendarSource('q3b_cups', [
            new CalendarEvent('1', 'Cup', new DateTimeImmutable('2031-03-05 12:00')),
        ]));
        $registry->add(SurfaceKeys::CALENDAR_SOURCE, new Q3bCalendarSource('q3b_broken', null));
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $id) {
            Announcement::findByPK($id)?->delete();
        }
        Calendar::invalidate();

        parent::tearDown();
    }

    public function test_sources_are_merged_in_time_order_and_a_failing_one_is_left_out(): void
    {
        $events = $this->mine($this->march());

        self::assertSame(
            ['q3b_wipes:1', 'q3b_cups:1', 'q3b_wipes:2'],
            array_map(static fn(CalendarEvent $e): string => $e->source . ':' . $e->id, $events),
        );
        self::assertSame('/wipes/1', $events[0]->url);
        self::assertSame(4, $events[0]->serverId);
        self::assertNull($events[2]->url);
    }

    public function test_filter_keeps_only_the_named_sources_without_asking_the_others(): void
    {
        $events = app(Calendar::class)->between(...[...$this->window(), ['q3b_cups']]);

        self::assertSame(['Cup'], array_column($events, 'title'));
        self::assertSame(0, $this->wipes->calls);
    }

    public function test_repeat_within_a_minute_does_not_ask_the_sources_again(): void
    {
        $this->march();
        $this->march();
        self::assertSame(1, $this->wipes->calls);

        Calendar::invalidate();
        $this->march();
        self::assertSame(2, $this->wipes->calls);
    }

    public function test_empty_window_asks_nobody(): void
    {
        [$from] = $this->window();

        self::assertSame([], app(Calendar::class)->between($from, $from));
        self::assertSame(0, $this->wipes->calls);
    }

    public function test_core_lists_only_published_announcements_for_everyone(): void
    {
        $this->announcement('Open day', 'published', 'all');
        $this->announcement('Draft day', 'draft', 'all');
        $this->announcement('Staff day', 'published', 'roles');

        self::assertArrayHasKey(AnnouncementsSource::KEY, app(Calendar::class)->sources());

        $titles = array_column(
            array_filter($this->march(), static fn(CalendarEvent $e): bool => $e->source === AnnouncementsSource::KEY),
            'title',
        );

        self::assertSame(
            ['Open day'],
            array_values(array_filter($titles, static fn(string $title): bool => str_ends_with($title, ' day'))),
        );
    }

    /** @return list<CalendarEvent> */
    private function march(): array
    {
        return app(Calendar::class)->between(...$this->window());
    }

    /**
     * @param list<CalendarEvent> $events
     * @return list<CalendarEvent>
     */
    private function mine(array $events): array
    {
        return array_values(array_filter($events, static fn(CalendarEvent $e): bool => str_starts_with(
            $e->source,
            'q3b_',
        )));
    }

    /** @return array{DateTimeImmutable, DateTimeImmutable} */
    private function window(): array
    {
        return [new DateTimeImmutable('2031-03-01'), new DateTimeImmutable('2031-04-01')];
    }

    private function announcement(string $title, string $status, string $audience): void
    {
        $row = new Announcement();
        $row->title = $title;
        $row->text = 'q3b';
        $row->status = $status;
        $row->audience = $audience;
        $row->countdownAt = new DateTimeImmutable('2031-03-20 20:00');
        $row->save();
        $this->created[] = $row->id;
    }
}
