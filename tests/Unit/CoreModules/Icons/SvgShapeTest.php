<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Icons;

use Flute\Core\Modules\Icons\Services\SvgShape;
use PHPUnit\Framework\TestCase;

final class SvgShapeTest extends TestCase
{
    public function test_unpainted_icon_gets_current_color_on_the_root(): void
    {
        self::assertSame(
            '<svg fill="currentColor" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>',
            SvgShape::currentColor('<svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>'),
        );
    }

    public function test_hardcoded_black_becomes_current_color(): void
    {
        $out = SvgShape::currentColor(
            '<svg viewBox="0 0 24 24" fill="none"><path fill="#000" d="M0 0"/><path stroke="black" d="M1 1"/>'
            . '<path style="fill:rgb(0, 0, 0)" d="M2 2"/><path fill="#000000" d="M3 3"/></svg>',
        );

        self::assertStringNotContainsStringIgnoringCase('#000', $out);
        self::assertStringNotContainsString('black', $out);
        self::assertStringNotContainsString('rgb(', $out);
        self::assertSame(4, substr_count($out, 'currentColor'));
        self::assertStringStartsWith('<svg viewBox="0 0 24 24" fill="none">', $out);
    }

    public function test_multicolour_icon_is_untouched(): void
    {
        $svg =
            '<svg viewBox="0 0 24 24"><path fill="#000" d="M0 0"/><path fill="#ff0000" d="M1 1"/>'
            . '<path fill="#00ff00" d="M2 2"/></svg>';

        self::assertSame($svg, SvgShape::currentColor($svg));
    }

    public function test_duotone_and_mask_icons_are_untouched(): void
    {
        $duotone = '<svg viewBox="0 0 256 256" fill="currentColor"><path d="M0 0" opacity=".2"/><path d="M1 1"/></svg>';
        $masked =
            '<svg viewBox="0 0 24 24"><defs><mask id="m"><path fill="#fff" d="M0 0"/><path fill="#000" d="M1 1"/>'
            . '</mask></defs><path fill="currentColor" d="M0 0h24v24H0z" mask="url(#m)"/></svg>';

        self::assertSame($duotone, SvgShape::currentColor($duotone));
        self::assertSame($masked, SvgShape::currentColor($masked));
    }

    public function test_wordmark_is_a_thin_strip_of_many_pieces(): void
    {
        $letters = '';
        for ($i = 0; $i < 8; $i++) {
            $letters .= 'M' . ( $i * 3 ) . ' 10h2v4h-2z';
        }

        self::assertTrue(SvgShape::isWordmark('<svg viewBox="0 0 24 24"><path d="' . $letters . '"/></svg>'));
        // A minus is just as wide, but it is one piece.
        self::assertFalse(SvgShape::isWordmark('<svg viewBox="0 0 24 24"><path d="M2 11h20v2H2z"/></svg>'));
        // A square mark made of many pieces.
        self::assertFalse(SvgShape::isWordmark(
            '<svg viewBox="0 0 24 24"><path d="M0 0h2v2H0zM4 4h2v2H4zM8 8h2v2H8zM12 12h2v2h-2zM16 16h2v2h-2zM20 20h2v2h-2zM1 1h1v1H1z"/></svg>',
        ));
    }
}
