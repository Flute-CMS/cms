<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Tests\Support\FluteTestCase;

final class FontRegistryTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-fonts-' . bin2hex(random_bytes(6));

        $this->write('core/geist/geist.css', "@font-face{font-family:'Geist';src:url('Geist-latin.woff2')}");
        $this->write('core/geist/Geist-latin.woff2', 'wOF2');
        $this->write('theme/standard/assets/fonts/Pixel.woff2', 'wOF2');
        $this->write(
            'theme/standard/theme.json',
            (string) json_encode([
                'name' => 'Standard',
                'fonts' => [['family' => 'Pixel Sans', 'files' => ['Pixel.woff2'], 'weight' => '400']],
            ]),
        );
        $this->write(
            'user/my-font/meta.json',
            (string) json_encode([
                'slug' => 'my-font',
                'family' => 'My Font',
                'faces' => [
                    ['weight' => '400', 'style' => 'normal', 'file' => '400-normal.woff2'],
                    ['weight' => '700', 'style' => 'normal', 'file' => '700-normal.woff2'],
                ],
            ]),
        );
        $this->write('public/my-font/400-normal.woff2', 'wOF2');
        $this->write('public/my-font/700-normal.woff2', 'wOF2');
    }

    protected function tearDown(): void
    {
        $this->purge($this->root);
    }

    public function test_one_list_carries_all_four_sources(): void
    {
        $families = $this->registry()->all();

        self::assertSame(
            [FontRegistry::SOURCE_SYSTEM, FontRegistry::SOURCE_SYSTEM, FontRegistry::SOURCE_SYSTEM],
            array_column(array_slice($families, 0, 3), 'source'),
        );
        self::assertSame(FontRegistry::SOURCE_CORE, $families['geist']['source']);
        self::assertSame(FontRegistry::SOURCE_THEME, $families['pixel-sans']['source']);
        self::assertSame(FontRegistry::SOURCE_USER, $families['my-font']['source']);
        self::assertSame(['system', 'serif', 'mono', 'geist', 'pixel-sans', 'my-font'], array_keys($families));
    }

    public function test_core_family_keeps_its_own_stylesheet_and_name(): void
    {
        $geist = $this->registry()->get('geist');

        self::assertSame('Geist', $geist['family']);
        self::assertSame('/assets/fonts/geist/geist.css', $geist['stylesheet']);
        self::assertSame([], $geist['faces']);
        self::assertSame('Geist, system-ui, sans-serif', $geist['stack']);
    }

    public function test_uploaded_family_exposes_published_faces(): void
    {
        $family = $this->registry()->get('my-font');

        self::assertTrue($family['available']);
        self::assertSame("'My Font', system-ui, sans-serif", $family['stack']);
        self::assertSame(
            [
                ['weight' => '400', 'style' => 'normal', 'url' => '/assets/fonts/studio/my-font/400-normal.woff2'],
                ['weight' => '700', 'style' => 'normal', 'url' => '/assets/fonts/studio/my-font/700-normal.woff2'],
            ],
            $family['faces'],
        );
    }

    public function test_theme_manifest_font_resolves_against_the_public_font_tree(): void
    {
        $family = $this->registry()->get('pixel-sans');

        self::assertTrue($family['available']);
        self::assertSame(
            [[
                'weight' => '400',
                'style' => 'normal',
                'url' => '/assets/fonts/themes/standard/Pixel.woff2',
                'file' => $this->root . '/theme/standard/assets/fonts/Pixel.woff2',
            ]],
            $family['faces'],
        );
    }

    public function test_theme_subsets_of_one_family_are_faces_with_a_weight_range_and_a_unicode_range(): void
    {
        $this->write('theme/standard/assets/fonts/inter-latin.woff2', 'wOF2');
        $this->write('theme/standard/assets/fonts/inter-cyrillic.woff2', 'wOF2');
        $this->write(
            'theme/standard/theme.json',
            (string) json_encode([
                'name' => 'Standard',
                'fonts' => [
                    [
                        'family' => 'Inter',
                        'weight' => '400 800',
                        'unicode-range' => 'U+0000-00FF, U+0131',
                        'files' => [
                            'inter-latin.woff2',
                        ],
                    ],
                    [
                        'family' => 'Inter',
                        'weight' => '400 800',
                        'unicode-range' => 'U+0400-045F',
                        'files' => [
                            'inter-cyrillic.woff2',
                        ],
                    ],
                    ['family' => 'Inter', 'unicode-range' => 'U+0000;}body{x:y', 'files' => ['inter-latin.woff2']],
                    ['family' => 'Geist'],
                ],
            ]),
        );

        $registry = $this->registry();
        $faces = $registry->get('inter')['faces'];

        self::assertSame(['400 800', '400 800'], array_column($faces, 'weight'));
        self::assertSame(['U+0000-00FF, U+0131', 'U+0400-045F'], array_column($faces, 'unicode-range'));
        self::assertSame(FontRegistry::SOURCE_CORE, $registry->get('geist')['source']);
        self::assertStringContainsString('font-weight:400 800;font-display:swap;src:url("/assets/fonts/themes/standard/inter-latin.woff2") '
        . 'format("woff2");unicode-range:U+0000-00FF, U+0131}', ( new SkinCompiler(
            fonts: $registry,
        ) )->catalog([$registry->get('inter')]));
    }

    public function test_a_missing_file_falls_back_to_the_system_stack(): void
    {
        unlink($this->root . '/public/my-font/700-normal.woff2');
        $registry = $this->registry();

        $family = $registry->get('my-font');
        self::assertFalse($family['available']);
        self::assertSame([], $family['faces']);

        $resolved = $registry->resolve("'My Font', system-ui, sans-serif");
        self::assertSame('my-font', $resolved['missing']);
        self::assertSame(FontRegistry::SYSTEM['system']['stack'], $resolved['value']);
    }

    public function test_a_present_family_is_returned_untouched(): void
    {
        $resolved = $this->registry()->resolve("'My Font', system-ui, sans-serif");

        self::assertNull($resolved['missing']);
        self::assertSame("'My Font', system-ui, sans-serif", $resolved['value']);
        self::assertSame('my-font', $resolved['family']['slug']);
    }

    public function test_unknown_and_system_stacks_never_report_a_missing_file(): void
    {
        $registry = $this->registry();

        self::assertNull($registry->match('Comic Sans MS, sans-serif'));
        self::assertNull($registry->resolve('Comic Sans MS, sans-serif')['missing']);
        self::assertSame('system', $registry->match('system-ui, sans-serif')['slug']);
        self::assertNull($registry->resolve('system-ui, sans-serif')['missing']);
    }

    public function test_family_name_and_slug_sanitization(): void
    {
        self::assertSame('My Font 2', FontRegistry::sanitizeFamily('  My<Font>_2!!  '));
        self::assertSame('my-font-2', FontRegistry::slug('  My<Font>_2!!  '));
        self::assertSame('Sans body display none', FontRegistry::sanitizeFamily("Sans'; } body { display:none"));
        self::assertSame('', FontRegistry::sanitizeFamily('*/{}'));
        self::assertSame('', FontRegistry::slug('*/{}'));
    }

    private function registry(): FontRegistry
    {
        return new FontRegistry($this->root . '/core', $this->root . '/user', $this->root . '/public', [
            $this->root . '/theme/standard/theme.json',
        ]);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->root . '/' . $relative;
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        file_put_contents($path, $contents);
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
}
