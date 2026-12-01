<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Calendar\Calendar;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Core\Modules\Sections\Sections\Catalog\CalendarSection;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CalendarSectionTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();
        Calendar::invalidate();
    }

    protected function tearDown(): void
    {
        Calendar::invalidate();
        parent::tearDown();
    }

    public function test_block_lists_what_is_ahead_or_still_running_soonest_first(): void
    {
        app(SurfaceRegistry::class)->add(SurfaceKeys::CALENDAR_SOURCE, new Q3bCalendarSource('q3b_block', [
            new CalendarEvent('later', 'Later', new DateTimeImmutable('+3 days')),
            new CalendarEvent('over', 'Over', new DateTimeImmutable('-5 hours'), new DateTimeImmutable('-1 hour')),
            new CalendarEvent(
                'running',
                'Running',
                new DateTimeImmutable('-3 days'),
                new DateTimeImmutable('+2 hours'),
            ),
            new CalendarEvent('soon', 'Soon', new DateTimeImmutable('+1 hour'), url: '/x'),
            new CalendarEvent('far', 'Far', new DateTimeImmutable('+80 days')),
        ]));

        $rows = array_values(array_filter(
            ( new CalendarSection() )->data(['limit' => '20', 'days' => '30'], new SectionContext())['events'] ?? [],
            static fn(array $row): bool => $row['source'] === 'q3b.q3b_block',
        ));

        self::assertSame(['Running', 'Soon', 'Later'], array_column($rows, 'title'));
        self::assertSame([true, false, false], array_column($rows, 'running'));
        self::assertSame('/x', $rows[1]['url']);
    }

    public function test_month_grid_sources_and_past_events_follow_the_settings(): void
    {
        $first = new DateTimeImmutable('first day of this month 00:00');
        app(SurfaceRegistry::class)->add(SurfaceKeys::CALENDAR_SOURCE, new Q3bCalendarSource('q3b_mine', [
            new CalendarEvent('start', 'Start of month', $first, $first->modify('+1 hour')),
            new CalendarEvent('next', 'Next month', $first->modify('+1 month +2 days')),
        ]));
        app(SurfaceRegistry::class)->add(SurfaceKeys::CALENDAR_SOURCE, new Q3bCalendarSource('q3b_other', [
            new CalendarEvent('other', 'Other source', new DateTimeImmutable('+1 hour')),
        ]));
        $titles = static fn(array $settings): array => array_column(
            ( new CalendarSection() )->data(
                $settings + ['limit' => '20', 'days' => '90'],
                new SectionContext(),
            )['events'] ?? [],
            'title',
        );
        $mine = ['sources' => [['source' => 'q3b_mine']]];

        self::assertNotContains('Other source', $titles($mine));
        self::assertContains('Other source', $titles([]));
        if ($first->modify('+1 hour') < new DateTimeImmutable()) {
            self::assertNotContains('Start of month', $titles($mine + ['show_past' => '']));
        }
        self::assertContains('Start of month', $titles($mine + ['show_past' => '1']));

        $month = ( new CalendarSection() )->data(
            $mine + ['layout' => 'month', 'show_past' => '1'],
            new SectionContext(),
        );
        self::assertSame($first->format('Y-m'), $month['month']);
        self::assertSame(['Start of month'], array_column($month['events'], 'title'));
        $html = (string) view('sections::sections.calendar', [
            'settings' => ['layout' => 'month'],
            'data' => $month,
        ])->render();
        self::assertStringContainsString('fs-calendar__grid', $html);
        self::assertStringContainsString('Start of month', $html);
        self::assertSame(1, substr_count($html, 'is-today'));
    }
}
