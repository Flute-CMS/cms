<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Mail;

use Flute\Core\Mail\EmailDocument;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EmailDocumentTest extends FluteTestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function bodies(): iterable
    {
        yield 'doctype' => ["<!DOCTYPE html>\n<html><body>x</body></html>", true];
        yield 'html tag with leading space and comment' => [
            "  <!-- mail -->\n<html lang=\"en\"><body>x</body></html>",
            true,
        ];
        yield 'fragment' => ['<p>Hello {name}</p>', false];
        yield 'plain text' => ['Hello', false];
        yield 'html later in the text' => ['<p>see</p><html>', false];
        yield 'htmlx tag is not html' => ['<htmlx>', false];
    }

    #[DataProvider('bodies')]
    public function test_detects_a_whole_document(string $body, bool $expected): void
    {
        self::assertSame($expected, EmailDocument::isDocument($body));
    }

    public function test_strips_active_content_but_keeps_the_design(): void
    {
        $out = EmailDocument::stripActive(
            '<html><head><style>p{color:red}</style><meta http-equiv="refresh" content="0;url=https://x">'
            . '<base href="https://evil"></head><body onload="x()">'
            . '<p style="margin:0" onclick=\'x()\'>Hi {name}</p><script>alert(1)</script>'
            . '<iframe src="https://x"></iframe><form action="https://x"><input></form>'
            . '<a href="javascript:alert(1)">a</a><a href=" JaVaScRiPt:x">b</a><img src="data:text/html,x">'
            . '<img src="data:image/png;base64,AAAA"><a href="https://ok.test">ok</a></body></html>',
        );

        self::assertStringContainsString('<style>p{color:red}</style>', $out);
        self::assertStringContainsString('<p style="margin:0">Hi {name}</p>', $out);
        self::assertStringContainsString('src="data:image/png;base64,AAAA"', $out);
        self::assertStringContainsString('href="https://ok.test"', $out);
        foreach ([
            '<script',
            'alert(1)</script>',
            '<iframe',
            '<form',
            '<base',
            'refresh',
            'onload',
            'onclick',
            'javascript:',
            'data:text',
        ] as $bad) {
            self::assertStringNotContainsStringIgnoringCase($bad, $out);
        }
    }
}
