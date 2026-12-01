<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Flute\Core\Debug\Exception\FluteSyntaxHighlighter;
use PHPUnit\Framework\TestCase;

final class FluteSyntaxHighlighterTest extends TestCase
{
    public function test_php_highlights_keywords_strings_and_comments(): void
    {
        $html = FluteSyntaxHighlighter::php('<?php // note' . "\n" . '$x = "hi"; return null;');

        self::assertStringContainsString('fx-tok-meta', $html);
        self::assertStringContainsString('fx-tok-comment', $html);
        self::assertStringContainsString('fx-tok-var', $html);
        self::assertStringContainsString('fx-tok-string', $html);
        self::assertStringContainsString('fx-tok-keyword', $html);
    }

    public function test_json_highlights_keys_and_literals(): void
    {
        $html = FluteSyntaxHighlighter::json("{\n  \"name\": \"Flute\",\n  \"ok\": true\n}");

        self::assertStringContainsString('fx-tok-key', $html);
        self::assertStringContainsString('fx-tok-string', $html);
        self::assertStringContainsString('fx-tok-keyword', $html);
    }
}
