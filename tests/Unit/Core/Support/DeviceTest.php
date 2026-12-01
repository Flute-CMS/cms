<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\Device;
use PHPUnit\Framework\TestCase;

final class DeviceTest extends TestCase
{
    /** The verdicts in the fixture were recorded from jenssegers/agent before it was removed. */
    public function testUserAgentsAreJudgedAsBefore(): void
    {
        $recorded = json_decode(
            (string) file_get_contents(__DIR__ . '/Fixtures/mobile-user-agents.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($recorded as [$userAgent, $mobile]) {
            self::assertSame($mobile, ( new Device($userAgent, '') )->isMobile(), $userAgent);
        }
    }

    public function testTheBrowsersOwnHintWins(): void
    {
        self::assertTrue(( new Device('Mozilla/5.0 (X11; Linux x86_64)', '?1') )->isMobile());
        self::assertTrue(( new Device('Mozilla/5.0 (Linux; Android 13; SM-X700)', '?0') )->isMobile());
    }
}
