<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\LocalReturn;
use PHPUnit\Framework\TestCase;

final class LocalReturnTest extends TestCase
{
    public function test_only_a_place_on_this_site_is_kept(): void
    {
        $host = 'site.test';
        self::assertSame('/bonuses?x=1', LocalReturn::sanitize('/bonuses?x=1', $host));
        self::assertSame('/bonuses', LocalReturn::sanitize('https://site.test/bonuses', $host));
        self::assertSame('/a?b=c', LocalReturn::sanitize('http://SITE.test/a?b=c#frag', $host));

        foreach ([
            '//evil.test/x',
            'https://evil.test/bonuses',
            'https://site.test.evil.test/',
            'https://user@site.test/',
            'javascript:alert(1)',
            '/\\evil.test',
            "/x\nSet-Cookie: a",
            '',
            null,
            ['/x'],
            'bonuses',
        ] as $bad) {
            self::assertNull(LocalReturn::sanitize($bad, $host), var_export($bad, true));
        }
    }
}
