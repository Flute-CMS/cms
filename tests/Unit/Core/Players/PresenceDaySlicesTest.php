<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Tests\Support\FluteTestCase;

final class PresenceDaySlicesTest extends FluteTestCase
{
    public function test_an_interval_is_cut_at_every_midnight_of_the_site_zone(): void
    {
        $zone = new DateTimeZone('Europe/Moscow');
        $from = ( new DateTimeImmutable('2026-10-08 23:50:00', $zone) )->getTimestamp();
        $to = ( new DateTimeImmutable('2026-10-10 00:05:00', $zone) )->getTimestamp();

        self::assertSame(
            ['2026-10-08' => 600, '2026-10-09' => 86400, '2026-10-10' => 300],
            PresenceLedger::slices($from, $to, $zone),
        );
        self::assertSame(86700 + 600, array_sum(PresenceLedger::slices($from, $to, new DateTimeZone('UTC'))));
    }

    public function test_the_day_belongs_to_the_site_zone_not_to_utc(): void
    {
        // 22:30 UTC is already the next day in Moscow.
        $from = ( new DateTimeImmutable('2026-10-08 22:30:00', new DateTimeZone('UTC')) )->getTimestamp();

        self::assertSame(
            ['2026-10-09' => 60],
            PresenceLedger::slices($from, $from + 60, new DateTimeZone('Europe/Moscow')),
        );
        self::assertSame(['2026-10-08' => 60], PresenceLedger::slices($from, $from + 60, new DateTimeZone('UTC')));
    }

    public function test_an_empty_or_reversed_interval_has_no_slices(): void
    {
        self::assertSame([], PresenceLedger::slices(100, 100, new DateTimeZone('UTC')));
        self::assertSame([], PresenceLedger::slices(200, 100, new DateTimeZone('UTC')));
    }

    public function test_a_day_with_a_clock_change_keeps_its_real_length(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');
        $from = ( new DateTimeImmutable('2026-10-25 00:00:00', $zone) )->getTimestamp();
        $to = ( new DateTimeImmutable('2026-10-26 00:00:00', $zone) )->getTimestamp();

        self::assertSame(['2026-10-25' => 90000], PresenceLedger::slices($from, $to, $zone));
    }
}
