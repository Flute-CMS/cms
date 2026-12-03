<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\AvatarFrames\Support\NickStyleLook;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The marker comment is the only record of the look a nickname style was built with. */
final class NickStyleLookTest extends FluteTestCase
{
    public function test_gradient_marker_restores_the_controls(): void
    {
        $look = NickStyleLook::parse("/* flute:gradient #ff0000 #00FF00 135 */\n& { background-image: none; }");

        self::assertSame('gradient', $look['look']);
        self::assertSame('#ff0000', $look['grad_from']);
        self::assertSame('#00FF00', $look['grad_to']);
        self::assertSame('135', $look['grad_dir']);
    }

    public function test_colour_and_animation_markers(): void
    {
        self::assertSame('#16a34a', NickStyleLook::parse('/* flute:color #16a34a */ & {}')['solid_color']);

        $shimmer = NickStyleLook::parse('/* flute:shimmer #111111 #eeeeee */');
        self::assertSame(['animation', 'shimmer', '#111111', '#eeeeee'], [
            $shimmer['look'],
            $shimmer['anim'],
            $shimmer['anim_color'],
            $shimmer['anim_color2'],
        ]);

        $pulse = NickStyleLook::parse('/* flute:pulse #3b82f6 */');
        self::assertSame(['animation', 'pulse', '#3b82f6'], [$pulse['look'], $pulse['anim'], $pulse['anim_color']]);

        self::assertSame('rainbow', NickStyleLook::parse('/* flute:rainbow */')['anim']);
    }

    #[DataProvider('ownCss')]
    public function test_css_without_a_readable_marker_is_the_admins_own(string $css): void
    {
        self::assertSame(NickStyleLook::CUSTOM, NickStyleLook::parse($css)['look']);
        self::assertSame($css, NickStyleLook::stripMarker($css), 'own CSS is never rewritten');
    }

    /** @return iterable<string, array{string}> */
    public static function ownCss(): iterable
    {
        yield 'plain declarations' => ['color: red; text-shadow: 0 0 2px red'];
        yield 'rules with a comment' => ["/* my style */\n& { color: red }"];
        yield 'marker not first' => ["& { color: red }\n/* flute:color #ff0000 */"];
        yield 'empty' => [''];
    }

    #[DataProvider('brokenMarkers')]
    public function test_a_broken_marker_falls_back_to_own_css(string $css): void
    {
        self::assertSame(NickStyleLook::CUSTOM, NickStyleLook::parse($css)['look']);
    }

    /** @return iterable<string, array{string}> */
    public static function brokenMarkers(): iterable
    {
        yield 'unknown look' => ['/* flute:sparkle #ff0000 */'];
        yield 'named colour' => ['/* flute:color red */'];
        yield 'direction off the list' => ['/* flute:gradient #ff0000 #00ff00 45 */'];
        yield 'missing colour' => ['/* flute:gradient #ff0000 135 */'];
        yield 'extra argument' => ['/* flute:pulse #ff0000 #00ff00 */'];
        yield 'colour where the direction goes' => ['/* flute:gradient #ff0000 #00ff00 #0000ff */'];
    }

    public function test_switching_to_own_css_drops_the_marker_only(): void
    {
        self::assertSame(
            '& { color: #abc; }',
            NickStyleLook::stripMarker("/* flute:color #abc */\n& { color: #abc; }"),
        );
    }
}
