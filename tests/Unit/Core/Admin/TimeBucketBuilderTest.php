<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Admin\Packages\Dashboard\Services\Support\TimeBucketBuilder;
use Flute\Tests\Support\FluteTestCase;

final class TimeBucketBuilderTest extends FluteTestCase
{
    private function builder(): TimeBucketBuilder
    {
        return new TimeBucketBuilder();
    }

    private function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }

    public function test_day_grouping_for_short_periods(): void
    {
        $now = new DateTimeImmutable('2024-03-15 12:34:56', $this->utc());

        $result = $this->builder()->buildBuckets($now, 7, $this->utc());

        self::assertSame('day', $result['groupBy']);
        self::assertCount(7, $result['buckets']);
        self::assertCount(7, $result['labels']);

        self::assertSame('2024-03-09 00:00:00', $result['buckets'][0]['start']->format('Y-m-d H:i:s'));
        self::assertSame('2024-03-10 00:00:00', $result['buckets'][0]['end']->format('Y-m-d H:i:s'));
        self::assertSame('2024-03-10 00:00:00', $result['buckets'][1]['start']->format('Y-m-d H:i:s'));
        self::assertSame('2024-03-16 00:00:00', $result['buckets'][6]['end']->format('Y-m-d H:i:s'));
    }

    public function test_day_grouping_boundary_at_14_days(): void
    {
        $now = new DateTimeImmutable('2024-03-15 00:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 14, $this->utc());

        self::assertSame('day', $result['groupBy']);
        self::assertCount(14, $result['buckets']);
    }

    public function test_week_grouping_for_medium_periods(): void
    {
        $now = new DateTimeImmutable('2024-03-15 09:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 30, $this->utc());

        self::assertSame('week', $result['groupBy']);
        // ceil(30 / 7) = 5 buckets.
        self::assertCount(5, $result['buckets']);

        $start0 = $result['buckets'][0]['start'];
        $end0 = $result['buckets'][0]['end'];
        self::assertSame(7 * 24 * 3600, $end0->getTimestamp() - $start0->getTimestamp());
        self::assertEquals($end0, $result['buckets'][1]['start']);

        self::assertSame('2024-03-16 00:00:00', $result['buckets'][4]['end']->format('Y-m-d H:i:s'));
    }

    public function test_week_grouping_boundary_at_90_days(): void
    {
        $now = new DateTimeImmutable('2024-03-15 00:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 90, $this->utc());

        self::assertSame('week', $result['groupBy']);
        // ceil(90 / 7) = 13 buckets.
        self::assertCount(13, $result['buckets']);
    }

    public function test_month_grouping_for_long_periods(): void
    {
        $now = new DateTimeImmutable('2024-03-15 09:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 365, $this->utc());

        self::assertSame('month', $result['groupBy']);
        // ceil(365 / 30) = 13 buckets.
        self::assertCount(13, $result['buckets']);

        self::assertEquals($result['buckets'][0]['end'], $result['buckets'][1]['start']);
    }

    public function test_month_grouping_boundary_just_over_90_days(): void
    {
        $now = new DateTimeImmutable('2024-03-15 00:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 91, $this->utc());

        self::assertSame('month', $result['groupBy']);
    }

    public function test_all_period_uses_365_day_fallback_supplied_by_caller(): void
    {
        // "all" maps to null period days; callers pass 365 as the fallback.
        $now = new DateTimeImmutable('2024-03-15 00:00:00', $this->utc());

        $result = $this->builder()->buildBuckets($now, 365, $this->utc());

        self::assertSame('month', $result['groupBy']);
        self::assertCount(13, $result['buckets']);
    }

    public function test_buckets_are_converted_to_db_timezone(): void
    {
        $appTz = new DateTimeZone('Europe/Berlin');
        $dbTz = $this->utc();
        // Midwinter: Berlin is UTC+1.
        $now = new DateTimeImmutable('2024-01-15 12:00:00', $appTz);

        $result = $this->builder()->buildBuckets($now, 7, $dbTz);

        // Local midnight start should be expressed as 23:00 the previous day in UTC.
        self::assertSame('UTC', $result['buckets'][0]['start']->getTimezone()->getName());
        self::assertSame('2024-01-08 23:00:00', $result['buckets'][0]['start']->format('Y-m-d H:i:s'));
    }

    public function test_dst_spring_forward_day_buckets_stay_contiguous(): void
    {
        // Germany springs forward on 2024-03-31 (02:00 -> 03:00).
        $appTz = new DateTimeZone('Europe/Berlin');
        $dbTz = $this->utc();
        $now = new DateTimeImmutable('2024-04-01 10:00:00', $appTz);

        $result = $this->builder()->buildBuckets($now, 7, $dbTz);

        self::assertSame('day', $result['groupBy']);
        self::assertCount(7, $result['buckets']);

        foreach ($result['buckets'] as $i => $bucket) {
            if ($i === 0) {
                continue;
            }
            self::assertEquals(
                $result['buckets'][$i - 1]['end'],
                $bucket['start'],
                "Bucket {$i} should start where the previous ended",
            );
        }

        // 7 day buckets for 2024-04-01 cover 03-26 .. 04-01; index 5 is the
        // DST spring-forward day (2024-03-31), which is only 23h wide in UTC.
        $dstDay = $result['buckets'][5];
        $widthHours = ( $dstDay['end']->getTimestamp() - $dstDay['start']->getTimestamp() ) / 3600;
        self::assertSame(23, (int) $widthHours);
    }
}
