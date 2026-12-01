<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\UrlSupport;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class UrlSupportHrefTest extends FluteTestCase
{
    /** @return iterable<string, array{string}> */
    public static function scriptSchemes(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'mixed case' => ['JaVaScRiPt:alert(1)'];
        yield 'leading space' => [' javascript:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'no scheme' => ['discord.gg/example'];
        yield 'tab inside the scheme' => ["java\tscript:alert(1)"];
        yield 'newline inside the scheme' => ["java\nscript:alert(1)"];
        yield 'leading control character' => ["\x01javascript:alert(1)"];
    }

    #[DataProvider('scriptSchemes')]
    public function test_a_link_that_is_not_a_web_address_is_not_printed_as_typed(string $url): void
    {
        self::assertFalse(UrlSupport::isHref($url));
    }

    /** @return iterable<string, array{string}> */
    public static function plainLinks(): iterable
    {
        yield 'https' => ['https://discord.gg/example'];
        yield 'http' => ['http://example.com/path?x=1'];
        yield 'mailto' => ['mailto:owner@example.com'];
        yield 'tel' => ['tel:+10000000000'];
        yield 'anchor' => ['#rules'];
        yield 'steam deep link' => ['steam://connect/1.2.3.4:27015'];
        yield 'scheme-relative' => ['//community.example/path'];
    }

    #[DataProvider('plainLinks')]
    public function test_a_web_address_is_printed_as_typed(string $url): void
    {
        self::assertTrue(UrlSupport::isHref($url));
    }

    public function test_a_saved_link_renders_as_the_address_it_was_saved_as(): void
    {
        self::assertSame('steam://connect/1.2.3.4:27015', UrlSupport::external('steam://connect/1.2.3.4:27015'));
        self::assertSame('https://discord.gg/example', UrlSupport::external('discord.gg/example'));
        self::assertSame('https://example.com', UrlSupport::external(' https://example.com '));
        self::assertNull(UrlSupport::external('/rules'));
    }
}
