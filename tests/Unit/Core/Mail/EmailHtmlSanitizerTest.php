<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Mail;

use Flute\Core\Mail\EmailHtmlSanitizer;
use Flute\Core\Mail\EmailRenderer;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EmailHtmlSanitizerTest extends FluteTestCase
{
    public function testDropsDangerousElementsWithTheirContent(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean(
            '<p>ok</p><script>alert(1)</script><style>p{}</style><iframe src="https://x"></iframe>'
            . '<svg><script>alert(2)</script></svg><form><input></form><object></object>',
        );

        self::assertSame('<p>ok</p>', $out);
    }

    public function testStripsEventHandlersStyleAndClass(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean(
            '<p onclick="x()" style="color:red" class="a" id="b">t</p><img src="https://e.x/a.png" onerror="x()" alt="a">',
        );

        self::assertStringNotContainsString('onclick', $out);
        self::assertStringNotContainsString('onerror', $out);
        self::assertStringNotContainsString('style=', $out);
        self::assertStringNotContainsString('class=', $out);
        self::assertStringNotContainsString('id=', $out);
        self::assertStringContainsString('src="https://e.x/a.png"', $out);
        self::assertStringContainsString('alt="a"', $out);
    }

    #[DataProvider('hostileUrls')]
    public function testRemovesUnsafeHrefs(string $href): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean('<a href="' . $href . '">x</a>');

        self::assertStringNotContainsString('href', $out);
        self::assertStringContainsString('>x</a>', $out);
    }

    /** @return iterable<string, array{string}> */
    public static function hostileUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'mixed case' => ['JaVaScRiPt:alert(1)'];
        yield 'tab inside scheme' => ["java\tscript:alert(1)"];
        yield 'entity encoded' => ['&#106;avascript:alert(1)'];
        yield 'leading space' => [' javascript:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'protocol relative' => ['//evil.example/x'];
    }

    public function testKeepsSafeLinksAndOpensThemInANewTab(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean(
            '<a href="https://example.com/?a=1&amp;b=2">x</a><a href="mailto:a@b.c">m</a><a href="/profile">p</a>',
        );

        self::assertStringContainsString('href="https://example.com/?a=1&amp;b=2"', $out);
        self::assertStringContainsString('href="mailto:a@b.c"', $out);
        self::assertStringContainsString('href="/profile"', $out);
        self::assertStringContainsString('target="_blank"', $out);
        self::assertStringContainsString('rel="noopener"', $out);
    }

    public function testImagesOnlyFromHttp(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean(
            '<img src="data:image/png;base64,AAA" alt="d"><img src="mailto:x" alt="m">',
        );

        self::assertStringNotContainsString('src=', $out);
    }

    public function testUnwrapsUnknownTagsButKeepsText(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean('<section><mark>kept</mark> text</section><!-- note -->');

        self::assertSame('kept text', $out);
    }

    public function testAppliesLayoutStylesPerTag(): void
    {
        $out = ( new EmailHtmlSanitizer() )->clean('<p style="x">a</p><h2>b</h2>', ['p' => 'margin:0;']);

        self::assertStringContainsString('<p style="margin:0;">a</p>', $out);
        self::assertStringContainsString('<h2>b</h2>', $out);
    }

    public function testKeepsUtf8Intact(): void
    {
        self::assertSame('<p>Привет, «мир» ⏳</p>', ( new EmailHtmlSanitizer() )->clean('<p>Привет, «мир» ⏳</p>'));
    }

    public function testFillEscapesValuesForHtmlAndLeavesUnknownPlaceholders(): void
    {
        $renderer = new EmailRenderer();
        $data = ['name' => '<b onmouseover="x">Eve</b> & "co"'];

        self::assertSame('Hi &lt;b onmouseover=&quot;x&quot;&gt;Eve&lt;/b&gt; &amp; &quot;co&quot; {missing}', $renderer->fill(
            'Hi {name} {missing}',
            $data,
            true,
        ));
        self::assertSame('Hi <b onmouseover="x">Eve</b> & "co"', $renderer->fill('Hi {name}', $data, false));
    }

    public function testButtonUrlTrustsOnlyUrlVariables(): void
    {
        $renderer = new EmailRenderer();
        $data = ['url' => 'https://site.test/reset/abc?x=1', 'id' => 'a b/../c', 'name' => 'javascript:alert(1)'];

        self::assertSame('https://site.test/reset/abc?x=1', $renderer->buttonUrl('{url}', $data));
        self::assertSame('https://site.test/pay/a%20b%2F..%2Fc', $renderer->buttonUrl(
            'https://site.test/pay/{id}',
            $data,
        ));
        self::assertNull($renderer->buttonUrl('{name}', $data), 'text variable must not become a scheme');
        self::assertNull($renderer->buttonUrl('javascript:alert(1)', $data));
        self::assertNull($renderer->buttonUrl('{unknown}', $data));
    }
}
