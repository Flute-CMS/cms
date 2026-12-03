<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Servers\ServerPlayerHistory;
use PHPUnit\Framework\TestCase;

final class ServerPlayerHistoryTest extends TestCase
{
    public function test_bucket_is_the_start_of_the_hour(): void
    {
        $hour = 1_790_172_000; // an exact hour boundary

        self::assertSame($hour, ServerPlayerHistory::bucket($hour));
        self::assertSame($hour, ServerPlayerHistory::bucket($hour + 1200));
        self::assertSame($hour, ServerPlayerHistory::bucket($hour + 3599));
        self::assertSame($hour + 3600, ServerPlayerHistory::bucket($hour + 3600));
    }

    public function test_series_fills_the_window_oldest_first_with_gaps_as_null(): void
    {
        $now = 1_790_172_000 + 1500;
        $last = ServerPlayerHistory::bucket($now);

        $series = ServerPlayerHistory::series(
            [
                $last => ['peak' => '7', 'total' => '15', 'samples' => '4'],
                $last - ( 2 * 3600 ) => ['peak' => 3, 'total' => 6, 'samples' => 2],
                $last - ( 30 * 3600 ) => ['peak' => 99, 'total' => 99, 'samples' => 1], // outside 24 h
            ],
            $now,
            24,
        );

        self::assertCount(24, $series);
        self::assertSame($last - ( 23 * 3600 ), $series[0]['hour']);
        self::assertSame($last, $series[23]['hour']);

        self::assertSame(['hour' => $last, 'peak' => 7, 'avg' => 3.8], $series[23]);
        self::assertSame(['hour' => $last - 3600, 'peak' => null, 'avg' => null], $series[22]);
        self::assertSame(3, $series[21]['peak']);
        self::assertSame(3.0, $series[21]['avg']);
        self::assertNotContains(99, array_column($series, 'peak'));
    }

    public function test_a_bucket_without_samples_is_a_gap_not_a_zero(): void
    {
        $now = 1_790_172_000;
        $series = ServerPlayerHistory::series([$now => ['peak' => 0, 'total' => 0, 'samples' => 0]], $now, 1);

        self::assertNull($series[0]['peak']);
        self::assertNull($series[0]['avg']);
    }
}
