<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\SectionText;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the layout prints in `<title>` and the meta tags: `{{ SectionText::of(…) }}`.
 */
final class SectionTextTest extends FluteTestCase
{
    /** What Blade's `{{ }}` does. */
    private static function printed(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
    }

    public static function titles(): array
    {
        return [
            'text' => ['Rock & "Roll" <3', 'Rock &amp; &quot;Roll&quot; &lt;3'],
            'markup' => ['</title><script>alert(1)</script>', '&lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt;'],
            'apostrophe' => ["Игрок's профиль", 'Игрок&#039;s профиль'],
        ];
    }

    #[DataProvider('titles')]
    public function test_raw_and_already_escaped_section_are_printed_escaped_once(string $raw, string $expected): void
    {
        self::assertSame($expected, self::printed(SectionText::plain($raw)), 'a section that holds raw text');
        self::assertSame(
            $expected,
            self::printed(SectionText::plain("\n    " . self::printed($raw) . "\n")),
            'a section the page filled with {{ }}',
        );
        self::assertStringNotContainsString('<script', self::printed(SectionText::plain(self::printed($raw))));
    }

    public function test_the_tracked_layouts_read_sections_through_it(): void
    {
        foreach (['app', 'error'] as $layout) {
            $source = (string) file_get_contents(self::projectPath(
                "app/Themes/standard/views/layouts/{$layout}.blade.php",
            ));

            self::assertStringNotContainsString(
                'View::yieldContent(',
                $source,
                "{$layout}: a section printed with {{ }} is escaped twice",
            );
            self::assertStringContainsString("SectionText::of('title')", $source);
        }
    }
}
