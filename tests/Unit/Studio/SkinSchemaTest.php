<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Skin\SkinSchema;
use Flute\Tests\Support\FluteTestCase;

final class SkinSchemaTest extends FluteTestCase
{
    public function test_unknown_tokens_are_dropped_with_a_report(): void
    {
        $result = SkinSchema::validate([
            'accent' => 'oklch(0.62 0.14 40)',
            'background-type' => 'gradient',
            '--accent' => '#ff0000',
            'shadow.large' => '0 4px 20px black',
        ]);

        self::assertSame(['accent' => 'oklch(0.62 0.14 40)'], $result['values']);
        self::assertSame(['background-type', '--accent', 'shadow.large'], array_column($result['dropped'], 'key'));
        self::assertSame(
            [SkinSchema::REASON_UNKNOWN_TOKEN, SkinSchema::REASON_UNKNOWN_TOKEN, SkinSchema::REASON_UNKNOWN_TOKEN],
            array_column($result['dropped'], 'reason'),
        );
    }

    public function test_enum_values_outside_the_dictionary_are_dropped(): void
    {
        $result = SkinSchema::validate([
            'radius.scale' => 'l',
            'density' => 'cozy',
            'surface.style' => 'glass',
            'motion' => 'insane',
            'type.scale' => 'large',
        ]);

        self::assertSame(
            [
                'radius.scale' => 'l',
                'surface.style' => 'glass',
                'type.scale' => 'large',
            ],
            $result['values'],
        );
        self::assertSame(['density', 'motion'], array_column($result['dropped'], 'key'));
        self::assertSame(
            [SkinSchema::REASON_INVALID_VALUE, SkinSchema::REASON_INVALID_VALUE],
            array_column($result['dropped'], 'reason'),
        );
    }

    public function test_color_values_accept_modern_syntax_and_reject_injection(): void
    {
        $result = SkinSchema::validate([
            'background' => 'oklch(0.9731 0.0044 100)',
            'foreground' => '#1f1f1e',
            'muted' => 'color-mix(in oklab, var(--foreground) 60%, transparent)',
            'border' => '}body{display:none',
            'separator' => 'url(javascript:alert(1))',
            'accent' => ['light' => 'expression(alert(1))'],
        ]);

        self::assertSame(
            [
                'background' => 'oklch(0.9731 0.0044 100)',
                'foreground' => '#1f1f1e',
                'muted' => 'color-mix(in oklab, var(--foreground) 60%, transparent)',
            ],
            $result['values'],
        );
        self::assertSame(['border', 'separator', 'accent.light'], array_column($result['dropped'], 'key'));
    }

    public function test_scheme_branches_are_filtered_and_ordered(): void
    {
        $result = SkinSchema::validate([
            'background' => ['dark' => '#101010', 'sepia' => '#f0e0d0', 'light' => '#ffffff'],
            'density' => ['dark' => 'airy'],
        ]);

        self::assertSame(['background' => ['light' => '#ffffff', 'dark' => '#101010']], $result['values']);
        self::assertSame(['background.sepia', 'density'], array_column($result['dropped'], 'key'));
        self::assertSame(SkinSchema::REASON_UNKNOWN_SCHEME, $result['dropped'][0]['reason']);
    }

    public function test_canonical_orders_tokens_and_collapses_identical_branches(): void
    {
        $canonical = SkinSchema::canonical([
            'motion' => 'subtle',
            'accent' => ['dark' => '#ff0000', 'light' => '#ff0000'],
            'background' => ['dark' => '#101010'],
        ]);

        self::assertSame(['background', 'accent', 'motion'], array_keys($canonical));
        self::assertSame('#ff0000', $canonical['accent']);
        self::assertSame(['dark' => '#101010'], $canonical['background']);
    }

    public function test_background_axes_accept_the_v1_shapes(): void
    {
        $gradient = [
            'type' => 'linear',
            'angle' => 135,
            'stops' => [['color' => '#f82e2e', 'pos' => 0], ['color' => '#101010', 'pos' => 100]],
        ];

        $result = SkinSchema::validate([
            'background.type' => ['light' => 'solid', 'dark' => 'gradient'],
            'background.gradient' => $gradient,
            'background.image' => ['url' => 'assets/uploads/hero.webp', 'fit' => 'tile', 'opacity' => 40],
            'elevation' => 'strong',
            'motion.speed' => 'fast',
        ]);

        self::assertSame([], $result['dropped']);
        self::assertSame(['light' => 'solid', 'dark' => 'gradient'], $result['values']['background.type']);
        self::assertSame($gradient, $result['values']['background.gradient']);
        self::assertSame(
            ['url' => '/assets/uploads/hero.webp', 'fit' => 'tile', 'opacity' => 40],
            $result['values']['background.image'],
        );
        self::assertSame('strong', $result['values']['elevation']);
        self::assertSame('fast', $result['values']['motion.speed']);
    }

    public function test_a_gradient_with_five_stops_is_rejected(): void
    {
        $stops = [];

        foreach ([0, 25, 50, 75, 100] as $position) {
            $stops[] = ['color' => '#101010', 'pos' => $position];
        }

        $result = SkinSchema::validate([
            'background.gradient' => ['type' => 'linear', 'angle' => 90, 'stops' => $stops],
        ]);

        self::assertSame([], $result['values']);
        self::assertSame(
            [['key' => 'background.gradient', 'reason' => SkinSchema::REASON_INVALID_VALUE]],
            $result['dropped'],
        );

        array_pop($stops);

        self::assertArrayHasKey(
            'background.gradient',
            SkinSchema::validate([
                'background.gradient' => ['type' => 'linear', 'angle' => 90, 'stops' => $stops],
            ])['values'],
        );
    }

    public function test_a_background_image_outside_the_media_library_is_rejected(): void
    {
        $result = SkinSchema::validate([
            'background.image' => [
                'light' => ['url' => 'https://cdn.example.com/hero.webp', 'fit' => 'cover', 'opacity' => 100],
                'dark' => ['url' => '/assets/uploads/../../config/app.php.png', 'fit' => 'cover', 'opacity' => 100],
            ],
        ]);

        self::assertSame([], $result['values']);
        self::assertSame(['background.image.light', 'background.image.dark'], array_column($result['dropped'], 'key'));
        self::assertSame(
            [SkinSchema::REASON_INVALID_VALUE, SkinSchema::REASON_INVALID_VALUE],
            array_column($result['dropped'], 'reason'),
        );
    }

    public function test_a_gradient_stop_colour_goes_through_the_css_sanitiser(): void
    {
        $result = SkinSchema::validate([
            'background.gradient' => [
                'type' => 'radial',
                'angle' => 0,
                'stops' => [
                    ['color' => 'color-mix(in srgb, #f82e2e 15%, transparent)', 'pos' => 0],
                    ['color' => 'url(javascript:alert(1))', 'pos' => 100],
                ],
            ],
        ]);

        self::assertSame([], $result['values']);
        self::assertSame(['background.gradient'], array_column($result['dropped'], 'key'));
    }

    public function test_css_property_is_derived_from_the_token_key(): void
    {
        self::assertSame('--surface-secondary', SkinSchema::cssProperty('surface.secondary'));
        self::assertSame('--radius-scale', SkinSchema::cssProperty('radius.scale'));
        self::assertSame('--font-body', SkinSchema::cssProperty('font.body'));
        self::assertSame('--background-gradient', SkinSchema::cssProperty('background.gradient'));
        self::assertSame('--motion-speed', SkinSchema::cssProperty('motion.speed'));
        self::assertTrue(SkinSchema::isSchemeAware('accent'));
        self::assertTrue(SkinSchema::isSchemeAware('background.gradient'));
        self::assertFalse(SkinSchema::isSchemeAware('surface.style'));
        self::assertFalse(SkinSchema::isSchemeAware('elevation'));

        $this->expectException(\InvalidArgumentException::class);
        SkinSchema::cssProperty('background-type');
    }
}
