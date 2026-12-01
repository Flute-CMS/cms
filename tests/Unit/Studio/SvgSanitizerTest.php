<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use PHPUnit\Framework\TestCase;

final class SvgSanitizerTest extends TestCase
{
    public function testDropsAnimationThatRewritesHref(): void
    {
        $svg = SvgSanitizer::clean(
            '<svg xmlns="http://www.w3.org/2000/svg"><a href="#x"><set attributeName="href" to="javascript:alert(1)"/>'
            . '<animate attributeName="href" values="javascript:alert(1)"/><rect width="1" height="1"/></a></svg>',
        );

        self::assertStringNotContainsString('javascript', $svg);
        self::assertStringNotContainsString('<a', $svg);
    }

    public function testDropsStyleElementAndForeignRoot(): void
    {
        self::assertStringNotContainsString(
            '<style',
            SvgSanitizer::clean(
                '<svg xmlns="http://www.w3.org/2000/svg"><style>@import url(//evil)</style><circle r="1"/></svg>',
            ),
        );
        self::assertSame('', SvgSanitizer::clean('<html><body/></html>'));
    }

    public function testKeepsShapesGradientsAndFilters(): void
    {
        $svg = SvgSanitizer::clean(
            '<svg xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="g"><stop offset="0"/></linearGradient>'
            . '<filter id="f"><feGaussianBlur stdDeviation="1"/></filter></defs>'
            . '<path d="M0 0" fill="url(#g)" filter="url(#f)"/></svg>',
        );

        self::assertStringContainsString('linearGradient', $svg);
        self::assertStringContainsString('feGaussianBlur', $svg);
        self::assertStringContainsString('fill="url(#g)"', $svg);
    }
}
