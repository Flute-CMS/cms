<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\TemplateScssCompiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** At-rules the sheets rely on come out as written: a descriptor rule at the top level, `@starting-style` inside its rule. */
final class TemplateScssCompilerAtRuleTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_an_at_rule_keeps_its_place(string $scss, string $expected): void
    {
        self::assertSame($expected, trim(( new TemplateScssCompiler() )->compile($scss, [], true)));
    }

    public function test_a_sheet_with_non_ascii_text_starts_with_its_first_rule(): void
    {
        $scss = '.a::after { content: "→"; }';

        self::assertSame('.a::after{content:"→"}', ( new TemplateScssCompiler() )->compile($scss, [], true));
        self::assertStringStartsWith('.a::after', ( new TemplateScssCompiler() )->compile($scss));
    }

    /** @return iterable<string, array{string, string}> */
    public static function cases(): iterable
    {
        yield 'property' => [
            "@property --x { syntax: '<number>'; inherits: true; initial-value: 0; }",
            '@property --x{syntax:"<number>";inherits:true;initial-value:0}',
        ];
        yield 'view-transition in media' => [
            '@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }',
            '@media(prefers-reduced-motion: no-preference){@view-transition{navigation:auto}}',
        ];
        yield 'starting-style keeps the rule it styles' => [
            '.a { opacity: 1; @starting-style { opacity: 0; } }',
            '.a{opacity:1}@starting-style{.a{opacity:0}}',
        ];
    }
}
