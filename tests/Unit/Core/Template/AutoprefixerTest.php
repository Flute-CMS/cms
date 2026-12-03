<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Autoprefixer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AutoprefixerTest extends TestCase
{
    #[DataProvider('twins')]
    public function test_a_twin_is_put_before_the_declaration_it_copies(string $css, string $expected): void
    {
        self::assertSame($expected, Autoprefixer::prefix($css));
    }

    /** @return iterable<string, array{string, string}> */
    public static function twins(): iterable
    {
        yield 'a listed property' => [
            '.a{user-select:none;color:red}',
            '.a{-webkit-user-select:none;user-select:none;color:red}',
        ];
        yield 'two vendors' => [
            '.a{text-size-adjust:100%}',
            '.a{-webkit-text-size-adjust:100%;-moz-text-size-adjust:100%;text-size-adjust:100%}',
        ];
        yield 'the spacing of the original' => [
            '.a { backdrop-filter: blur(4px); }',
            '.a { -webkit-backdrop-filter: blur(4px);backdrop-filter: blur(4px); }',
        ];
        yield 'a semicolon and braces inside a quoted address' => [
            '.a{mask:url("data:image/svg+xml;utf8,%3Csvg{}%3E") center;top:0}',
            '.a{-webkit-mask:url("data:image/svg+xml;utf8,%3Csvg{}%3E") center;mask:url("data:image/svg+xml;utf8,%3Csvg{}%3E") center;top:0}',
        ];
        yield 'a semicolon inside a bare address' => [
            '.a{mask-image:url(data:image/png;base64,AA;BB)}',
            '.a{-webkit-mask-image:url(data:image/png;base64,AA;BB);mask-image:url(data:image/png;base64,AA;BB)}',
        ];
        yield 'the longer name is its own property' => [
            '.a{mask-size:cover}',
            '.a{-webkit-mask-size:cover;mask-size:cover}',
        ];
        yield 'background-clip only for text' => [
            '.a{background-clip:text}.b{background-clip:padding-box}',
            '.a{-webkit-background-clip:text;background-clip:text}.b{background-clip:padding-box}',
        ];
        yield 'inside the at-rules the old parser lost' => [
            '@starting-style{.a{opacity:0}}.a[hidden]{display:none}@container c (min-width:1px){.b{hyphens:auto}}',
            '@starting-style{.a{opacity:0}}.a[hidden]{display:none}@container c (min-width:1px){.b{-webkit-hyphens:auto;hyphens:auto}}',
        ];
        yield 'a property renamed since' => [
            '.a{mask-border:url(a.svg) 30 fill}',
            '.a{-webkit-mask-box-image:url(a.svg) 30 fill;mask-border:url(a.svg) 30 fill}',
        ];
        yield 'compositing operators under their older names' => [
            '.a{mask-composite:exclude, add}',
            '.a{-webkit-mask-composite:xor, source-over;mask-composite:exclude, add}',
        ];
        yield 'text-decoration as a shorthand of several parts' => [
            '.a{text-decoration:underline wavy red !important}.b{text-decoration:none}',
            '.a{-webkit-text-decoration:underline wavy red !important;text-decoration:underline wavy red !important}.b{text-decoration:none}',
        ];
        yield 'stretch as a size, and only as a size' => [
            '.a{width:stretch;align-items:stretch;min-height:stretch !important}',
            '.a{width:-webkit-fill-available;width:-moz-available;width:stretch;align-items:stretch;min-height:-webkit-fill-available !important;min-height:-moz-available !important;min-height:stretch !important}',
        ];
        yield 'a transition of a listed property' => [
            '.a{transition:opacity .2s,backdrop-filter .3s cubic-bezier(.3,.7,0,1) !important}',
            '.a{transition:opacity .2s,backdrop-filter .3s cubic-bezier(.3,.7,0,1),-webkit-backdrop-filter .3s cubic-bezier(.3,.7,0,1) !important}',
        ];
        yield 'a block without its closing brace' => [
            '.a{user-select:none',
            '.a{-webkit-user-select:none;user-select:none',
        ];
    }

    #[DataProvider('untouched')]
    public function test_what_is_not_a_declaration_to_copy_is_left_as_written(string $css): void
    {
        self::assertSame($css, Autoprefixer::prefix($css));
    }

    /** @return iterable<string, array{string}> */
    public static function untouched(): iterable
    {
        yield 'the author wrote the twin' => ['.a{-webkit-user-select:none;user-select:none}'];
        yield 'the twin comes after' => ['.a{backdrop-filter:blur(1px);-webkit-backdrop-filter:blur(1px)}'];
        yield 'a comment, a string and a custom property' => [
            '/* user-select: none; */.a{content:"user-select:none;";--user-select:none}',
        ];
        yield 'a property named in a value' => ['.a{will-change:backdrop-filter;transition-property:mask}'];
        yield 'a transition the author prefixed' => ['.a{transition:mask .2s,-webkit-mask .2s}'];
        yield 'a size already given its older name' => ['.a{width:-webkit-fill-available;width:stretch}'];
        yield 'a feature query' => ['@supports (hyphens: auto){.a{top:0}}'];
        yield 'syntax the old parser dropped' => [
            '.a{box-shadow:0 0 0 1px rgb(0 0 0 / .45);background:color-mix(in srgb,red 10%,transparent);animation-timeline:view()}',
        ];
        yield 'nothing' => [''];
    }

    public function test_a_second_pass_adds_nothing(): void
    {
        $once = Autoprefixer::prefix(
            '.a{user-select:none;mask:none;width:stretch;transition:mask 1s}@media print{.b{print-color-adjust:exact}}',
        );

        self::assertSame($once, Autoprefixer::prefix($once));
    }

    public function test_only_twins_are_added_to_a_stylesheet(): void
    {
        $css = str_repeat(
            '.a{top:1px;user-select:none;box-shadow:0 0 0 1px rgb(0 0 0 / .4)}@layer x{.b{left:0}}.c{right:0}',
            4000,
        );
        $out = Autoprefixer::prefix($css);

        self::assertSame($css, str_replace('-webkit-user-select:none;', '', $out));
        self::assertSame(4000, substr_count($out, '-webkit-user-select:none;'));
    }
}
