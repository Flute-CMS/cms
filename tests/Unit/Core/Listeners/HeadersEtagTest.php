<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Listeners;

use Flute\Core\Listeners\HeadersListener;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class HeadersEtagTest extends TestCase
{
    private static function etag(string $html): string
    {
        return ( new ReflectionMethod(HeadersListener::class, 'etagOf') )->invoke(null, $html);
    }

    public function test_the_same_page_rendered_twice_keeps_its_etag(): void
    {
        $a = '<meta name="csrf-token" content="stateless:1:aa:bb"><span id="field-error-blank-3575"></span><p aria-describedby="field-description-q-12">';
        $b = '<meta name="csrf-token" content="stateless:2:cc:dd"><span id="field-error-blank-3574"></span><p aria-describedby="field-description-q-7">';

        self::assertSame(self::etag($a), self::etag($b));
        self::assertSame(
            self::etag('<span id="field-error-items-2-title--3575">'),
            self::etag('<span id="field-error-items-2-title--3574">'),
            'a repeater field keeps its own number',
        );
        self::assertNotSame(
            self::etag('<span id="field-error-items-2-title--1">'),
            self::etag('<span id="field-error-items-3-title--1">'),
        );
    }

    public function test_random_menu_editor_and_connect_ids_keep_the_etag(): void
    {
        self::assertSame(
            self::etag(
                '<div id="menu-0a1b2c3d-11"></div><div id="quick-actions-0a1b2c3d-5"></div><div id="editor-0a1b2c3d-9"></div><div id="server-connect-4-7"></div>',
            ),
            self::etag(
                '<div id="menu-0a1b2c3d-12"></div><div id="quick-actions-0a1b2c3d-6"></div><div id="editor-0a1b2c3d-8"></div><div id="server-connect-4-3"></div>',
            ),
        );
        self::assertNotSame(
            self::etag('<div id="server-connect-4-7"></div>'),
            self::etag('<div id="server-connect-5-7"></div>'),
        );
    }

    public function test_a_changed_page_gets_another_etag(): void
    {
        self::assertNotSame(
            self::etag('<p>one</p><span id="field-error-x-1">'),
            self::etag('<p>two</p><span id="field-error-x-1">'),
        );
    }
}
