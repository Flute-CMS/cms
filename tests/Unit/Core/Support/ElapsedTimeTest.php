<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Support\ElapsedTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ElapsedTimeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function clockChanges(): iterable
    {
        yield 'october, clocks go back' => ['2026-10-25 01:30:00.123456', '02:30:00.123456 +01:00 Europe/Berlin'];
        yield 'march, clocks go forward' => ['2026-03-29 01:30:00.123456', '04:30:00.123456 +02:00 Europe/Berlin'];
    }

    #[DataProvider('clockChanges')]
    public function test_shifting_across_the_berlin_clock_change_preserves_elapsed_seconds(
        string $start,
        string $expected,
    ): void {
        $before = new DateTimeImmutable($start, new DateTimeZone('Europe/Berlin'));
        $after = ElapsedTime::shift($before, 7200);

        self::assertSame(7200, $after->getTimestamp() - $before->getTimestamp());
        self::assertSame($expected, $after->format('H:i:s.u P e'));
        self::assertEquals($before, ElapsedTime::shift($after, -7200));
    }
}
