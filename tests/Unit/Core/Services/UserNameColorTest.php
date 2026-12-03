<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\ProfileColorService;
use Flute\Core\Services\UserNameRenderer;
use Flute\Tests\Support\FluteTestCase;

/**
 * A role colour is data, so a name painted with it must still reach 4.5:1 on both themes.
 */
final class UserNameColorTest extends FluteTestCase
{
    public function test_a_role_colour_is_readable_on_both_themes(): void
    {
        foreach (['#ffd700', '#00ff88', '#ff0000', '#222222', '#ffffff', '#000000', '#888888'] as $hex) {
            $style = UserNameRenderer::readableColor($hex);
            self::assertStringStartsWith(
                'color: ' . $hex,
                $style,
                'a browser without light-dark() keeps the role colour',
            );
            self::assertSame(1, preg_match('/light-dark\((#[0-9a-f]{6}), (#[0-9a-f]{6})\)/i', $style, $m), $style);
            self::assertGreaterThanOrEqual(4.5, ProfileColorService::contrast($m[1], '#f4f4f5'), $hex . ' on light');
            self::assertGreaterThanOrEqual(4.5, ProfileColorService::contrast($m[2], '#1a1b1e'), $hex . ' on dark');
        }

        self::assertStringContainsString(
            'light-dark(#1d4ed8, ',
            UserNameRenderer::readableColor('#1d4ed8'),
            'a colour that reads on the light theme stays as set there',
        );
    }
}
