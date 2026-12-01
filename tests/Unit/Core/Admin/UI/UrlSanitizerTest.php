<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Support\UrlSanitizer;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class UrlSanitizerTest extends FluteTestCase
{
    public function test_accepts_relative_protocol_relative_and_http_urls(): void
    {
        self::assertSame('/admin/users/1', UrlSanitizer::sanitize('/admin/users/1'));
        self::assertSame('//cdn.example.com/x.js', UrlSanitizer::sanitize('//cdn.example.com/x.js'));
        self::assertSame('https://example.com/docs', UrlSanitizer::sanitize('https://example.com/docs'));
        self::assertSame('mailto:a@b.com', UrlSanitizer::sanitize('mailto:a@b.com'));
    }

    #[DataProvider('dangerousUrls')]
    public function test_rejects_dangerous_schemes(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlSanitizer::sanitize($url);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dangerousUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'spaced javascript' => ['  javascript:alert(1)'],
            'data' => ['data:text/html,<script>'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'file' => ['file:///etc/passwd'],
            'mixed case' => ['JaVaScRiPt:alert(1)'],
        ];
    }

    public function test_rejects_control_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlSanitizer::sanitize("java\nscript:alert(1)");
    }

    public function test_clean_returns_null_for_unsafe(): void
    {
        self::assertNull(UrlSanitizer::clean('javascript:alert(1)'));
        self::assertSame('/ok', UrlSanitizer::clean('/ok'));
        self::assertFalse(UrlSanitizer::isSafe('data:x'));
        self::assertTrue(UrlSanitizer::isSafe('/ok'));
    }
}
