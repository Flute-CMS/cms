<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\TemplateScssCompiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A slash between plain values stays a separator; with a variable or in parentheses it divides. */
final class TemplateScssCompilerSlashTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_a_slash_separates_or_divides(string $scss, string $expected): void
    {
        self::assertSame($expected, trim(( new TemplateScssCompiler() )->compile($scss, [], true)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function cases(): iterable
    {
        yield 'grid-area' => ['.a { grid-area: 1 / 1; }', '.a{grid-area:1/1}'];
        yield 'grid-area of three' => ['.a { grid-area: 1 / 2 / span 2; }', '.a{grid-area:1/2/span 2}'];
        yield 'grid-template' => ['.a { grid-template: auto / 1fr 1fr; }', '.a{grid-template:auto/1fr 1fr}'];
        yield 'font shorthand' => ['.a { font: 12px/1.5 sans-serif; }', '.a{font:12px/1.5 sans-serif}'];
        yield 'a variable divides' => ['$w: 16; .a { aspect-ratio: $w / 8; }', '.a{aspect-ratio:2}'];
        yield 'interpolation keeps the slash' => ['$w: 16; .a { aspect-ratio: #{$w} / 9; }', '.a{aspect-ratio:16/9}'];
        yield 'parentheses divide' => [
            '.a { aspect-ratio: (4 / 2); width: (10px / 2); }',
            '.a{aspect-ratio:2;width:5px}',
        ];
    }
}
