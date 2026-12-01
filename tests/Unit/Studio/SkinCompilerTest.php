<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Core\Modules\Studio\Skin\SkinCss;
use Flute\Tests\Support\FluteTestCase;

final class SkinCompilerTest extends FluteTestCase
{
    private const VALUES = [
        'background' => ['light' => '#ffffff', 'dark' => '#101010'],
        'accent' => 'oklch(0.62 0.14 40)',
        'radius.scale' => 'l',
        'motion' => 'subtle',
    ];

    private string $directory;

    private string $fontRoot;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/flute-skin-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->purge($this->directory);
    }

    private function purge(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->purge($entry) : unlink($entry);
        }

        if (is_dir($directory)) {
            rmdir($directory);
        }
    }

    public function test_hash_ignores_key_order_and_scheme_shape(): void
    {
        $compiler = $this->compiler();

        $shuffled = [
            'motion' => 'subtle',
            'radius.scale' => 'l',
            'accent' => ['dark' => 'oklch(0.62 0.14 40)', 'light' => 'oklch(0.62 0.14 40)'],
            'background' => ['dark' => '#101010', 'light' => '#ffffff'],
        ];

        self::assertSame($compiler->hash(self::VALUES), $compiler->hash($shuffled));
        self::assertSame($compiler->css(self::VALUES), $compiler->css($shuffled));
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $compiler->hash(self::VALUES));
    }

    public function test_hash_changes_when_any_value_changes(): void
    {
        $compiler = $this->compiler();
        $changed = self::VALUES;
        $changed['background']['dark'] = '#0a0a0a';

        self::assertNotSame($compiler->hash(self::VALUES), $compiler->hash($changed));
    }

    public function test_one_bundle_carries_both_schemes(): void
    {
        $css = $this->compiler()->css(self::VALUES);

        self::assertStringContainsString(
            ':root,:root[data-theme]{--accent:oklch(0.62 0.14 40);--radius-scale:l;--radius:0.75rem;',
            $css,
        );
        self::assertStringContainsString('--radius-6:24px;--motion:subtle}', $css);
        self::assertStringContainsString(
            ':root[data-theme="light"]{--background:#ffffff;--logo-dark-display:none;--logo-light-display:initial}',
            $css,
        );
        self::assertStringContainsString(
            ':root[data-theme="dark"]{--background:#101010;--logo-dark-display:initial;--logo-light-display:none}',
            $css,
        );
        self::assertStringContainsString('@media (prefers-reduced-motion:reduce){:root{--motion:none}}', $css);
    }

    public function test_the_logo_follows_how_dark_the_background_is_not_the_scheme_name(): void
    {
        $css = $this->compiler()->css(['background' => '#0b0c0e']);

        self::assertStringContainsString(
            ':root,:root[data-theme]{--background:#0b0c0e;--logo-dark-display:initial;--logo-light-display:none}',
            $css,
            'a palette dark in both schemes shows the logo made for dark backgrounds in the light scheme too',
        );
        self::assertSame([], SkinCss::logo('var(--surface)'), 'an unreadable colour leaves the scheme default');
    }

    public function test_tokens_outside_the_dictionary_never_reach_the_file(): void
    {
        $compiler = $this->compiler();
        $css = $compiler->css(
            self::VALUES
            + [
                'background-type' => 'gradient',
                'border' => '}body{display:none',
            ],
        );

        self::assertStringNotContainsString('background-type', $css);
        self::assertStringNotContainsString('body{display:none', $css);
        self::assertSame($compiler->hash(self::VALUES), $compiler->hash(self::VALUES + ['background-type' => 'x']));
    }

    public function test_a_gradient_background_paints_the_body_layer_in_both_schemes(): void
    {
        $css = $this->compiler()->css([
            'background.type' => ['light' => 'solid', 'dark' => 'gradient'],
            'background.gradient' => [
                'dark' => [
                    'type' => 'linear',
                    'angle' => 135,
                    'stops' => [['color' => '#f82e2e', 'pos' => 0], ['color' => '#101010', 'pos' => 100]],
                ],
            ],
        ]);

        self::assertStringContainsString(
            ':root[data-theme="light"]{--background-type:solid;--page-gradient:none;--background-layer:none}',
            $css,
        );
        self::assertStringContainsString(
            ':root[data-theme="dark"]{--background-type:gradient;--page-gradient:none;'
            . '--background-layer:var(--background-gradient, none);'
            . '--background-gradient:linear-gradient(135deg, #f82e2e 0%, #101010 100%)}',
            $css,
        );
        self::assertStringContainsString(SkinCss::BODY_RULE, $css);
    }

    public function test_a_radial_gradient_and_an_image_reach_the_same_layer_variable(): void
    {
        $compiler = $this->compiler();

        $radial = $compiler->css([
            'background.type' => 'gradient',
            'background.gradient' => [
                'type' => 'radial',
                'angle' => 0,
                'stops' => [['color' => '#000000', 'pos' => 0], ['color' => '#ffffff', 'pos' => 60]],
            ],
        ]);

        self::assertStringContainsString(
            '--background-gradient:radial-gradient(circle, #000000 0%, #ffffff 60%)',
            $radial,
        );

        $image = $compiler->css([
            'background.type' => 'image',
            'background.image' => ['url' => '/assets/uploads/hero.webp', 'fit' => 'tile', 'opacity' => 40],
        ]);

        self::assertStringContainsString('--background-layer:var(--background-image, none)', $image);
        self::assertStringContainsString(
            '--background-image:url("/assets/uploads/hero.webp");--background-size:auto;'
            . '--background-repeat:repeat;--background-opacity:0.4',
            $image,
        );
    }

    public function test_the_body_rule_only_appears_when_a_background_axis_is_set(): void
    {
        self::assertStringNotContainsString('body::after', $this->compiler()->css(self::VALUES));
    }

    public function test_elevation_lands_in_the_shadow_variables_the_kit_reads(): void
    {
        $compiler = $this->compiler();
        $soft = $compiler->css(['elevation' => 'soft']);

        self::assertStringContainsString('--elevation:soft', $soft);
        self::assertStringContainsString('--shadow-small:0 1px 3px rgba(0,0,0,0.08)', $soft);
        self::assertStringContainsString('--shadow-medium:0 2px 8px rgba(0,0,0,0.08)', $soft);
        self::assertStringContainsString('--shadow-large:0 4px 20px rgba(0,0,0,0.08)', $soft);
        self::assertStringContainsString('--overlay-shadow:', $soft);
        self::assertStringContainsString('--shadow-popover:', $soft);

        $flat = $compiler->css(['elevation' => 'none']);

        foreach ([
            '--shadow-small',
            '--shadow-medium',
            '--shadow-large',
            '--shadow-popover',
            '--overlay-shadow',
        ] as $property) {
            self::assertStringContainsString($property . ':none', $flat);
        }

        self::assertNotSame($compiler->hash(['elevation' => 'soft']), $compiler->hash(['elevation' => 'strong']));
    }

    public function test_radius_scale_lands_in_the_radius_variables_the_theme_and_kit_read(): void
    {
        $compiler = $this->compiler();
        $seen = [];

        foreach ([
            'none' => '0px',
            's' => '0.25rem',
            'm' => '0.5rem',
            'l' => '0.75rem',
            'full' => '1rem',
        ] as $scale => $base) {
            $css = $compiler->css(['radius.scale' => $scale]);

            self::assertStringContainsString('--radius-scale:' . $scale . ';', $css);
            self::assertStringContainsString('--radius:' . $base . ';', $css);

            foreach (range(1, 6) as $step) {
                self::assertMatchesRegularExpression('/--radius-' . $step . ':\d+(px)?[;}]/', $css, $scale);
            }

            $seen[] = substr($css, (int) strpos($css, '--radius:'));
        }

        self::assertCount(5, array_unique($seen), 'every option draws different corners');
        self::assertStringContainsString('--radius-4:0;', $compiler->css(['radius.scale' => 'none']));
        self::assertStringContainsString(
            '--radius-4:8px;',
            $compiler->css(['radius.scale' => 'm']),
            'm is the theme default',
        );
        self::assertStringContainsString('--field-radius:9999px', $compiler->css(['radius.scale' => 'full']));
    }

    public function test_motion_speed_drives_the_transition_variable(): void
    {
        $compiler = $this->compiler();

        self::assertStringContainsString(':root,:root[data-theme]{--motion-speed:slow;--transition:0.32s}', $compiler->css([
            'motion.speed' => 'slow',
        ]));
        self::assertStringContainsString(':root,:root[data-theme]{--motion-speed:fast;--transition:0.12s}', $compiler->css([
            'motion.speed' => 'fast',
        ]));
    }

    public function test_write_is_idempotent_and_named_by_hash(): void
    {
        $compiler = $this->compiler();
        $first = $compiler->write(self::VALUES);

        self::assertFileExists($first['path']);
        self::assertSame('theme-' . $first['hash'] . '.css', $first['file']);
        self::assertSame('/assets/theme/theme-' . $first['hash'] . '.css', $first['url']);
        self::assertSame($compiler->css(self::VALUES), file_get_contents($first['path']));

        $second = $compiler->write(self::VALUES);
        self::assertSame($first['hash'], $second['hash']);
        self::assertCount(1, glob($this->directory . '/theme-*.css') ?: []);
    }

    public function test_prune_keeps_three_newest_and_drops_the_expired_rest(): void
    {
        $names = ['a', 'b', 'c', 'd', 'e', 'f'];
        $expired = time() - SkinCompiler::RETAIN_SECONDS - 60;

        foreach ($names as $index => $name) {
            $file = $this->directory . '/theme-' . $name . '.css';
            file_put_contents($file, ':root{}');
            touch($file, $expired + $index);
        }

        $pruned = $this->compiler()->prune();

        self::assertSame(['theme-c.css', 'theme-b.css', 'theme-a.css'], $pruned);
        self::assertSame(
            ['theme-d.css', 'theme-e.css', 'theme-f.css'],
            array_map('basename', glob($this->directory . '/theme-*.css') ?: []),
        );
    }

    public function test_prune_spares_the_current_file_and_anything_inside_the_retention_window(): void
    {
        $expired = time() - SkinCompiler::RETAIN_SECONDS - 60;

        foreach (['current', 'a', 'b', 'c', 'd'] as $index => $name) {
            $file = $this->directory . '/theme-' . $name . '.css';
            file_put_contents($file, ':root{}');
            touch($file, $expired + $index);
        }

        $fresh = $this->directory . '/theme-fresh.css';
        file_put_contents($fresh, ':root{}');
        touch($fresh, time() - 10);

        $pruned = $this->compiler()->prune('current');

        self::assertSame(['theme-b.css', 'theme-a.css'], $pruned);
        self::assertFileExists($this->directory . '/theme-current.css');
        self::assertFileExists($fresh);
    }

    public function test_only_the_two_selected_families_reach_the_bundle(): void
    {
        $css = $this->compiler($this->fonts())->css(
            self::VALUES
            + [
                'font.body' => "'My Font', system-ui, sans-serif",
                'font.display' => 'Geist, system-ui, sans-serif',
            ],
        );

        self::assertStringStartsWith('@import url("/assets/fonts/geist/geist.css");' . "\n", $css);
        self::assertStringContainsString(
            "@font-face{font-family:'My Font';font-style:italic;font-weight:700;font-display:swap;"
            . 'src:url("/assets/fonts/studio/my-font/700-italic.woff2") format("woff2")}',
            $css,
        );
        self::assertStringContainsString("--font-body:'My Font', system-ui, sans-serif", $css);
        self::assertStringNotContainsString('unbounded', $css);
        self::assertSame(1, substr_count($css, '@font-face'));
    }

    public function test_a_missing_font_file_falls_back_to_the_system_stack(): void
    {
        $values = self::VALUES + ['font.body' => "'My Font', system-ui, sans-serif"];
        $fonts = $this->fonts();
        $before = $this->compiler($fonts)->hash($values);

        unlink($this->fontRoot . '/public/my-font/700-italic.woff2');
        $compiled = $this->compiler($this->fonts())->compile($values);

        self::assertStringNotContainsString('@font-face', $compiled['css']);
        self::assertStringContainsString('--font-body:' . FontRegistry::SYSTEM['system']['stack'], $compiled['css']);
        self::assertSame(
            [[
                'key' => 'font.body',
                'reason' => SkinCompiler::REASON_MISSING_FONT,
                'family' => 'my-font',
                'fallback' => FontRegistry::SYSTEM['system']['stack'],
            ]],
            $compiled['journal'],
        );
        self::assertNotSame($before, $compiled['hash']);
    }

    private function compiler(?FontRegistry $fonts = null): SkinCompiler
    {
        return new SkinCompiler($this->directory, $fonts);
    }

    private function fonts(): FontRegistry
    {
        if (!isset($this->fontRoot)) {
            $this->fontRoot = $this->directory . '/fonts';
            $this->put('core/geist/geist.css', "@font-face{font-family:'Geist';src:url('Geist.woff2')}");
            $this->put(
                'user/my-font/meta.json',
                (string) json_encode([
                    'family' => 'My Font',
                    'faces' => [['weight' => '700', 'style' => 'italic', 'file' => '700-italic.woff2']],
                ]),
            );
            $this->put('public/my-font/700-italic.woff2', 'wOF2');
        }

        return new FontRegistry($this->fontRoot . '/core', $this->fontRoot . '/user', $this->fontRoot . '/public', []);
    }

    private function put(string $relative, string $contents): void
    {
        $path = $this->fontRoot . '/' . $relative;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }

        file_put_contents($path, $contents);
    }
}
