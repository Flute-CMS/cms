<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Support\UrlSanitizer;
use Flute\Tests\Support\FluteTestCase;

final class UrlSanitizerTest extends FluteTestCase
{
    public function test_accepts_http_https_and_internal_paths(): void
    {
        self::assertSame('https://example.com/x', UrlSanitizer::sanitize('https://example.com/x'));
        self::assertSame('http://example.com', UrlSanitizer::sanitize('http://example.com'));
        self::assertSame('/servers', UrlSanitizer::sanitize('/servers'));
    }

    public function test_rejects_dangerous_and_malformed(): void
    {
        self::assertNull(UrlSanitizer::sanitize('javascript:alert(1)'));
        self::assertNull(UrlSanitizer::sanitize('JaVaScRiPt:alert(1)'));
        self::assertNull(UrlSanitizer::sanitize("java\tscript:alert(1)")); // control-char обход
        self::assertNull(UrlSanitizer::sanitize('data:text/html,<b>x</b>'));
        self::assertNull(UrlSanitizer::sanitize('vbscript:msgbox'));
        self::assertNull(UrlSanitizer::sanitize('//evil.com')); // protocol-relative
        self::assertNull(UrlSanitizer::sanitize('/\\evil.com')); // `/\` == `//` in browsers
        self::assertNull(UrlSanitizer::sanitize('example.com')); // без схемы и не путь
        self::assertNull(UrlSanitizer::sanitize(''));
    }
}
