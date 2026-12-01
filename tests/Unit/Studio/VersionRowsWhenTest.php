<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Wire\VersionRows;
use PHPUnit\Framework\TestCase;

final class VersionRowsWhenTest extends TestCase
{
    public function test_a_stored_utc_stamp_is_shown_on_the_site_clock(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Moscow');

        try {
            self::assertSame('15.10.2026 21:22', VersionRows::when('2026-10-15 18:22:22'));
        } finally {
            date_default_timezone_set($zone);
        }
    }
}
