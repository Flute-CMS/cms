<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use DateTimeImmutable;
use Flute\Admin\Packages\Server\Support\PlayerHistoryChart;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Tests\Support\FluteTestCase;

final class ChartPeriodTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
    }

    public function test_presets_pick_bucket_size_and_count(): void
    {
        $now = new DateTimeImmutable('2026-09-23 15:40:00');

        $day = ChartPeriod::preset('24h', $now);
        self::assertSame(['hour', 24, 'hour'], [$day->bucket, count($day->labels()), $day->x()]);

        $week = ChartPeriod::preset('7d', $now);
        self::assertSame(['day', 7, 'date'], [$week->bucket, count($week->labels()), $week->x()]);

        self::assertCount(30, ChartPeriod::preset('30d', $now)->labels());

        $quarter = ChartPeriod::preset('90d', $now);
        self::assertSame(['week', 13, 'week'], [$quarter->bucket, count($quarter->labels()), $quarter->x()]);
    }

    public function test_custom_range_scales_buckets_with_span_and_rejects_bad_input(): void
    {
        self::assertSame('hour', ChartPeriod::custom('2026-09-01', '2026-09-02')?->bucket);
        self::assertCount(48, ChartPeriod::custom('2026-09-01', '2026-09-02')?->labels() ?? []);
        self::assertSame('day', ChartPeriod::custom('2026-09-20', '2026-09-01')?->bucket, 'reversed ends are swapped');
        self::assertCount(20, ChartPeriod::custom('2026-09-01', '2026-09-20')?->labels() ?? []);
        self::assertSame('week', ChartPeriod::custom('2026-01-01', '2026-09-01')?->bucket);
        self::assertNull(ChartPeriod::custom('2024-01-01', '2026-01-01'), 'over MAX_DAYS');
        self::assertNull(ChartPeriod::custom('yesterday', '2026-01-01'));
        $future = ChartPeriod::custom('2099-01-02', '2099-01-01');
        self::assertNotNull($future);
        self::assertSame('hour', $future->bucket, 'future days are cut at today');
        self::assertLessThanOrEqual(time() + 86_400, $future->to->getTimestamp());
    }

    public function test_from_input_falls_back_to_default_for_unknown_or_disallowed_periods(): void
    {
        self::assertSame('7d', ChartPeriod::fromInput(['period' => 'bogus'], ['24h', '7d'], '7d')->key);
        self::assertSame('7d', ChartPeriod::fromInput(['period' => '90d'], ['24h', '7d'], '7d')->key);
        self::assertSame(
            '7d',
            ChartPeriod::fromInput(
                ['period' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-03'],
                ['24h', '7d'],
                '7d',
            )->key,
        );
        self::assertSame(
            'custom',
            ChartPeriod::fromInput(
                ['period' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-03'],
                ['7d', 'custom'],
                '7d',
            )->key,
        );
    }

    public function test_collect_groups_items_and_leaves_empty_buckets_null(): void
    {
        $period = ChartPeriod::custom('2026-09-01', '2026-09-03');
        self::assertNotNull($period);
        [$from] = $period->range();

        $items = [$from + 10, $from + 20, $from + ( 86400 * 2 ) + 5, $from - 1, $from + ( 86400 * 3 )];
        $counts = $period->collect($items, static fn(int $t): int => $t, static fn(array $b): int => count($b));

        self::assertSame([2, null, 1], $counts);
        self::assertNull($period->indexOf($from - 1));
        self::assertSame(2, $period->indexOf($from + ( 86400 * 3 ) - 1));
    }

    public function test_previous_is_the_window_of_the_same_length_right_before(): void
    {
        $period = ChartPeriod::preset('7d', new DateTimeImmutable('2026-09-23 15:40:00'));
        $prev = $period->previous();

        self::assertSame($period->range()[0], $prev->range()[1]);
        self::assertSame($period->range()[1] - $period->range()[0], $prev->range()[1] - $prev->range()[0]);
        self::assertCount(7, $prev->labels());
    }

    public function test_first_keeps_the_leading_buckets(): void
    {
        $period = ChartPeriod::preset('7d', new DateTimeImmutable('2026-09-23 15:40:00'));

        self::assertSame(array_slice($period->labels(), 0, 4), $period->first(4)->labels());
        self::assertSame($period->range(), $period->first(7)->range());
    }

    public function test_total_uses_source_total_or_aggregates_the_first_series(): void
    {
        $cfg = ['series' => [['data' => [1, null, 3, 0]]]];

        self::assertSame(4, \Flute\Admin\UI\Support\ChartSources::total($cfg));
        self::assertSame(3, \Flute\Admin\UI\Support\ChartSources::total($cfg, 'max'));
        self::assertSame(0, \Flute\Admin\UI\Support\ChartSources::total($cfg, 'last'));
        self::assertEqualsWithDelta(1.33, \Flute\Admin\UI\Support\ChartSources::total($cfg, 'avg'), 0.01);
        self::assertSame(550.5, \Flute\Admin\UI\Support\ChartSources::total($cfg + ['total' => 550.5]));
        self::assertNull(\Flute\Admin\UI\Support\ChartSources::total(['series' => [['data' => [null]]]]));
    }

    public function test_player_history_keeps_unwatched_hours_as_gaps(): void
    {
        $period = ChartPeriod::preset('24h', new DateTimeImmutable('2026-09-23 15:40:00'));
        $starts = $period->starts();
        $hours = array_map(static fn(int $t): array => ['hour' => $t, 'peak' => null, 'avg' => null], $starts);
        $hours[23] = ['hour' => $starts[23], 'peak' => 2, 'avg' => 1.8];

        $cfg = PlayerHistoryChart::build($period, $hours, 20);

        self::assertCount(24, $cfg['series'][0]['data']);
        self::assertNull($cfg['series'][0]['data'][0]);
        self::assertSame(2, $cfg['series'][0]['data'][23]);
        self::assertSame(20, $cfg['max']);
        self::assertSame([2, 1.8, 1], [
            $cfg['stats'][0]['value'],
            $cfg['stats'][1]['value'],
            $cfg['stats'][3]['value'],
        ]);
    }
}
