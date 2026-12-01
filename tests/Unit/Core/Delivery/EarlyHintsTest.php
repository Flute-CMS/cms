<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\EarlyHints;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class EarlyHintsTest extends TestCase
{
    public function test_the_head_preloads_become_link_values(): void
    {
        $html =
            '<!doctype html><html><head>'
            . '<link rel="preload" href="https://s.test/fonts/Geist-latin.woff2" as="font" type="font/woff2" crossorigin fetchpriority="high">'
            . '<link rel="preload" href="https://s.test/css/main.css?v=1" as="style">'
            . '<link href="https://s.test/css/main.css?v=1" rel="stylesheet">'
            . '<link rel="preconnect" href="https://cdn.test">'
            . '<link rel="preload" href="https://s.test/x" as="fetch">'
            . '</head><body><link rel="preload" href="https://s.test/late.css" as="style"></body></html>';

        self::assertSame(
            [
                '<https://s.test/fonts/Geist-latin.woff2>; rel=preload; as=font; type="font/woff2"; crossorigin',
                '<https://s.test/css/main.css?v=1>; rel=preload; as=style',
            ],
            EarlyHints::fromHtml($html),
        );
    }

    public function test_a_fragment_without_head_has_no_hints(): void
    {
        self::assertSame([], EarlyHints::fromHtml('<div><link rel="preload" href="/a.css" as="style"></div>'));
    }

    public function test_an_attribute_cannot_inject_another_header_value(): void
    {
        $hints = EarlyHints::fromHtml(
            "<head><link rel=\"preload\" href=\"/a b.css\r\nX: y\" as=\"style\" type=\"text/css\r\nX: y\"></head>",
        );

        self::assertSame(['</a%20b.css%0D%0AX:%20y>; rel=preload; as=style'], $hints);
    }

    public function test_only_a_plain_navigation_gets_hints(): void
    {
        $page = Request::create('/forum', 'GET', server: ['HTTP_ACCEPT' => 'text/html,*/*']);
        $htmx = Request::create('/forum', 'GET', server: ['HTTP_ACCEPT' => 'text/html', 'HTTP_HX_REQUEST' => 'true']);
        $fetch = Request::create('/api/x', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $post = Request::create('/forum', 'POST', server: ['HTTP_ACCEPT' => 'text/html']);
        $frame = Request::create('/forum', 'GET', server: [
            'HTTP_ACCEPT' => 'text/html',
            'HTTP_SEC_FETCH_MODE' => 'cors',
        ]);

        self::assertTrue(EarlyHints::isNavigation($page));
        self::assertFalse(EarlyHints::isNavigation($htmx));
        self::assertFalse(EarlyHints::isNavigation($fetch));
        self::assertFalse(EarlyHints::isNavigation($post));
        self::assertFalse(EarlyHints::isNavigation($frame));
        self::assertFalse(EarlyHints::isNavigation(Request::create('/admin/players', 'GET', server: [
            'HTTP_ACCEPT' => 'text/html',
        ])));
    }
}
