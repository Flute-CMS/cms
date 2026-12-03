<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Skin\Contrast;
use PHPUnit\Framework\TestCase;

final class ContrastTest extends TestCase
{
    public function test_wcag_ratio_and_parsing(): void
    {
        self::assertEqualsWithDelta(21.0, Contrast::ratio('#000', 'white'), 0.01);
        self::assertSame([139 / 255, 92 / 255, 246 / 255, 1.0], Contrast::rgba('#8b5cf6'));
        self::assertEqualsWithDelta(0.5, Contrast::rgba('rgb(1 2 3 / 50%)')[3], 0.001);
        self::assertEqualsWithDelta(0.5, Contrast::rgba('#00000080')[3], 0.01);
        self::assertEqualsWithDelta(1.0, Contrast::rgba('hsl(0, 100%, 50%)')[0], 0.002);
        self::assertEqualsWithDelta(1.0, Contrast::rgba('hsla(120deg 100% 50% / .3)')[1], 0.002);
        self::assertNull(Contrast::rgba('url(x)'));
    }

    public function test_translucent_colour_is_laid_over_its_background(): void
    {
        self::assertEqualsWithDelta(1.0, Contrast::ratioOver([0.0, 0.0, 0.0, 0.0], [1.0, 1.0, 1.0]), 0.001);
        self::assertGreaterThan(
            Contrast::ratioOver([0.0, 0.0, 0.0, 0.3], [1.0, 1.0, 1.0]),
            Contrast::ratioOver([0.0, 0.0, 0.0, 1.0], [1.0, 1.0, 1.0]),
        );
    }

    public function test_ink_reads_on_its_background(): void
    {
        self::assertSame('#111111', Contrast::inkOn('#ffd400'));
        self::assertSame('#ffffff', Contrast::inkOn('#1a1b1e'));
        self::assertSame('#ffffff', Contrast::inkOn('not a colour'));
    }
}
