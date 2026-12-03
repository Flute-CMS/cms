<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Calendar;

use DateTimeImmutable;
use Flute\Core\Calendar\CalendarEvent;
use Flute\Tests\Support\FluteTestCase;

final class CalendarEventTest extends FluteTestCase
{
    public function test_only_site_paths_and_http_links_survive(): void
    {
        $event = static fn(string $url): ?string => ( new CalendarEvent(
            '1',
            'T',
            new DateTimeImmutable(),
            url: $url,
        ) )->from('s')->url;

        self::assertSame('/wipes', $event('/wipes'));
        self::assertSame('https://example.test/x', $event('https://example.test/x'));
        self::assertNull($event('//evil.example'));
        self::assertNull($event('/\\evil.example'));
        self::assertNull($event('javascript:alert(1)'));
    }
}
