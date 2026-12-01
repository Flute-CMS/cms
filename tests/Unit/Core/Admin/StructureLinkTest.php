<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Core\Support\UrlSupport;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class StructureLinkTest extends FluteTestCase
{
    #[DataProvider('links')]
    public function test_a_menu_or_footer_link_is_never_script(string $url, bool $allowed): void
    {
        self::assertSame($allowed, UrlSupport::isLink($url));
    }

    /** @return array<string, array{string, bool}> */
    public static function links(): array
    {
        return [
            'path' => ['/shop', true],
            'anchor' => ['#rules', true],
            'https' => ['https://discord.gg/abc', true],
            'bare domain' => ['t.me/site', true],
            'mailto' => ['mailto:owner@example.com', true],
            'steam' => ['steam://connect/1.2.3.4:27015', true],
            'tel' => ['tel:+15550100', true],
            'leading control before the scheme' => ["\x01javascript:alert(1)", false],
            'javascript' => ['javascript:alert(1)', false],
            'javascript mixed case' => ['JaVaScRiPt:alert(1)', false],
            'javascript after slashes' => ['javascript://x/%0aalert(1)', false],
            'data' => ['data:text/html,<script>alert(1)</script>', false],
            'vbscript' => ['vbscript:msgbox(1)', false],
            'tab inside the scheme' => ["java\tscript:alert(1)", false],
            'newline inside the scheme' => ["java\nscript:alert(1)", false],
            'too long' => ['/' . str_repeat('a', 255), false],
            'longest allowed' => ['/' . str_repeat('a', 254), true],
        ];
    }
}
