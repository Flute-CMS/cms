<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Studio\Inserts\ElementFingerprint;
use PHPUnit\Framework\TestCase;

final class ElementFingerprintTest extends TestCase
{
    public function test_normalizes_client_payload(): void
    {
        $fp = ElementFingerprint::fromArray([
            'tag' => 'A',
            'id' => 'yoyo-3kx9a2f1',
            'classes' => ['nav__link', 'is-active', 'active', 'btn', 'css-1x2y3z4', 'studio-texts-hover', 'nav__link'],
            'attrs' => [
                'href' => '/servers',
                'data-fs-view' => 'flute::x',
                'data-fs-insert' => 'i1',
                'data-studio-label' => 'x',
                'data-state' => 'open',
                'data-id' => 'abc123def456',
                'data-kind' => 'primary',
                'role' => 'link',
                'title' => 'dropped: not a stable attribute',
                'aria-label' => 'Servers',
                'onclick' => 'evil()',
            ],
            'root' => '#site-header',
            'path' => ['nav:1', 'ul:1', 'li:2'],
            'text' => "  Servers \n list ",
            'view' => 'flute::components.navbar',
            'ordinal' => '2',
        ]);

        self::assertSame('a', $fp->tag);
        self::assertSame('', $fp->id, 'hash-like id is not an anchor');
        self::assertSame(['btn', 'nav__link'], $fp->classes);
        self::assertSame(
            ['aria-label' => 'Servers', 'data-kind' => 'primary', 'href' => '/servers', 'role' => 'link'],
            $fp->attrs,
        );
        self::assertSame(['nav:1', 'ul:1', 'li:2'], $fp->path);
        self::assertSame('Servers list', $fp->text);
        self::assertSame(2, $fp->ordinal);
        self::assertEquals($fp, ElementFingerprint::fromArray($fp->toArray()), 'stored form round-trips');
    }

    public function test_href_only_counts_on_links(): void
    {
        $fp = ElementFingerprint::fromArray(['tag' => 'div', 'attrs' => ['href' => '/x', 'name' => 'q']]);

        self::assertSame(['name' => 'q'], $fp->attrs);
    }

    public function test_volatile_values(): void
    {
        foreach (['a1b2c3d4', 'css-1x2y3z4', 'row-1712345678', 'deadbeef12'] as $value) {
            self::assertTrue(ElementFingerprint::volatile($value), $value);
        }

        foreach (['header', 'col-md-6', 'grid-cols-12', 'h1', 'nav__item--2', '/profile/3'] as $value) {
            self::assertFalse(ElementFingerprint::volatile($value), $value);
        }
    }

    public function test_rejects_garbage(): void
    {
        foreach ([
            [],
            ['tag' => ''],
            ['tag' => 'di v'],
            ['tag' => 'script'],
            ['tag' => 'head'],
            ['tag' => str_repeat('a', 40)],
        ] as $raw) {
            try {
                ElementFingerprint::fromArray($raw);
                self::fail('accepted ' . json_encode($raw));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_bad_parts_are_dropped_not_fatal(): void
    {
        $fp = ElementFingerprint::fromArray([
            'tag' => 'div',
            'path' => ['div:1', 'bad step', ['x'], 'span:0', 'p:3'],
            'root' => '<script>',
            'view' => 'x"><script>',
            'attrs' => 'nope',
            'classes' => [str_repeat('c', 200), 'ok'],
            'text' => str_repeat('я', 200),
            'ordinal' => -5,
        ]);

        self::assertSame(['div:1', 'p:3'], $fp->path);
        self::assertSame('', $fp->root);
        self::assertSame('', $fp->view);
        self::assertSame([], $fp->attrs);
        self::assertSame(['ok'], $fp->classes);
        self::assertSame(80, mb_strlen($fp->text));
        self::assertSame(0, $fp->ordinal);
    }
}
