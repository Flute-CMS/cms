<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Support\RichTextSanitizer;
use Flute\Tests\Support\FluteTestCase;

final class RichTextSanitizerTest extends FluteTestCase
{
    public function test_strips_scripts_and_event_handlers_keeps_safe_markup(): void
    {
        $out = RichTextSanitizer::sanitize('<p onclick="x()">Привет <strong>мир</strong></p><script>alert(1)</script>');
        self::assertStringContainsString('<strong>мир</strong>', $out);
        self::assertStringNotContainsString('<script', $out);
        self::assertStringNotContainsString('onclick', $out);
    }

    public function test_neutralizes_javascript_href(): void
    {
        $out = RichTextSanitizer::sanitize('<a href="javascript:alert(1)">x</a>');
        self::assertStringNotContainsString('javascript:', $out);
    }
}
