<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\NicknameStyleCss;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class NicknameStyleCssTest extends FluteTestCase
{
    public function test_bare_declarations_are_wrapped_in_the_scope(): void
    {
        self::assertSame('.nick-style--neon{color:red;text-shadow:0 0 4px currentColor;}', NicknameStyleCss::scope(
            'color: red; text-shadow: 0 0 4px currentColor',
            'neon',
        ));
    }

    public function test_ampersand_and_descendant_selectors_are_scoped(): void
    {
        self::assertSame('.nick-style--x:hover{color:red;}.nick-style--x::before{content:"*";}.nick-style--x b{color:blue;}', NicknameStyleCss::scope(
            '&:hover{color:red} &::before{content:"*"} b{color:blue}',
            'x',
        ));
    }

    public function test_keyframes_are_renamed_and_references_follow(): void
    {
        $css = NicknameStyleCss::scope(
            '& { animation: glow 2s infinite } @keyframes glow { from { opacity: 0 } to { opacity: 1 } }',
            'g',
        );

        self::assertSame(
            '.nick-style--g{animation:nick-g-glow 2s infinite;}@keyframes nick-g-glow{from{opacity:0;}to{opacity:1;}}',
            $css,
        );
    }

    public function test_media_blocks_are_kept_and_scoped_inside(): void
    {
        self::assertSame('@media (prefers-reduced-motion: reduce){.nick-style--m{animation:none;}}', NicknameStyleCss::scope(
            '@media (prefers-reduced-motion: reduce) { & { animation: none } }',
            'm',
        ));
    }

    /** @return iterable<string, array{string}> */
    public static function escapes(): iterable
    {
        yield 'sibling combinator' => ['& ~ div{display:none}'];
        yield 'adjacent combinator' => ['& + *{display:none}'];
        yield 'ampersand not first' => ['html &{display:none}'];
        yield 'foreign class suffix' => ['&-other{display:none}'];
        yield 'import' => ['@import url(https://evil.test/x.css);'];
        yield 'font-face' => ['@font-face{font-family:x;src:url(https://evil.test/f.woff)}'];
        yield 'remote url' => ['background:url(https://evil.test/p.png)'];
        yield 'protocol-relative url' => ['background:url(//evil.test/p.png)'];
        yield 'javascript url' => ['background:url("javascript:alert(1)")'];
        yield 'escaped url' => ['background:\\75 rl(https://evil.test/p.png)'];
        yield 'expression' => ['width:expression(alert(1))'];
        yield 'image-set' => ['background:image-set("https://evil.test/p.png" 1x)'];
        yield 'fixed overlay' => ['position: fixed'];
        yield 'style breakout' => ['</style><script>alert(1)</script>'];
        yield 'nested rule' => ['&{ b { color: red } }'];
    }

    #[DataProvider('escapes')]
    public function test_escape_attempts_never_reach_the_output(string $css): void
    {
        self::assertSame('', NicknameStyleCss::scope($css, 'x'));
    }

    public function test_bare_element_selector_stays_inside_the_scope(): void
    {
        self::assertSame('.nick-style--x body{display:none;}', NicknameStyleCss::scope('body{display:none}', 'x'));
    }

    public function test_local_and_inline_urls_are_allowed(): void
    {
        self::assertSame('.nick-style--u{background:url(/assets/img/x.png);}', NicknameStyleCss::scope(
            'background:url(/assets/img/x.png)',
            'u',
        ));
        self::assertStringContainsString('data:image/png', NicknameStyleCss::scope(
            'background:url(data:image/png;base64,AAAA)',
            'u',
        ));
    }

    public function test_invalid_slug_yields_nothing(): void
    {
        self::assertSame('', NicknameStyleCss::scope('color:red', 'Bad Slug}'));
    }
}
