<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Fonts\FontCatalog;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Tests\Support\FluteTestCase;

final class FontCatalogTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-catalog-' . bin2hex(random_bytes(6));

        $this->write('core/geist/geist.css', "@font-face{font-family:'Geist';src:url('Geist-latin.woff2')}");
        $this->write('theme/standard/assets/fonts/Pixel.woff2', 'wOF2');
        $this->write(
            'theme/standard/theme.json',
            (string) json_encode([
                'fonts' => [['family' => 'Pixel Sans', 'files' => ['Pixel.woff2'], 'weight' => '400']],
            ]),
        );
        $this->write(
            'user/my-font/meta.json',
            (string) json_encode([
                'family' => 'My Font',
                'faces' => [['weight' => '400', 'style' => 'normal', 'file' => '400-normal.woff2']],
            ]),
        );
        $this->write('public/my-font/400-normal.woff2', 'wOF2');
    }

    protected function tearDown(): void
    {
        $this->purge($this->root);
    }

    public function test_every_source_is_its_own_named_group(): void
    {
        $groups = $this->catalog()->groups();

        self::assertSame(['core', 'system', 'theme', 'user'], array_keys($groups));
        self::assertSame(['geist'], array_column($groups['core'], 'slug'));
        self::assertSame(['system', 'serif', 'mono'], array_column($groups['system'], 'slug'));
        self::assertSame(['pixel-sans'], array_column($groups['theme'], 'slug'));
        self::assertSame(['my-font'], array_column($groups['user'], 'slug'));
    }

    public function test_every_item_carries_the_stack_the_picker_renders_it_with(): void
    {
        $groups = $this->catalog()->groups();

        self::assertSame(
            [
                'slug' => 'my-font',
                'family' => 'My Font',
                'stack' => "'My Font', system-ui, sans-serif",
                'source' => FontRegistry::SOURCE_USER,
                'available' => true,
            ],
            $groups['user'][0],
        );
        self::assertSame(FontRegistry::SYSTEM['mono']['stack'], $groups['system'][2]['stack']);
    }

    public function test_a_family_whose_file_vanished_stays_listed_but_unavailable(): void
    {
        unlink($this->root . '/public/my-font/400-normal.woff2');

        $item = $this->catalog()->groups()['user'][0];

        self::assertSame('my-font', $item['slug']);
        self::assertFalse($item['available']);
    }

    public function test_the_settings_catalog_carries_every_family_imports_first(): void
    {
        $css = $this->catalog()->css();

        self::assertStringStartsWith('@import url("/assets/fonts/geist/geist.css");', $css);
        self::assertStringContainsString("@font-face{font-family:'Pixel Sans'", $css);
        self::assertStringContainsString("@font-face{font-family:'My Font'", $css);
        self::assertStringContainsString('font-display:swap', $css);
        self::assertStringNotContainsString('system-ui', $css);
    }

    public function test_a_single_family_face_is_emitted_on_its_own(): void
    {
        $registry = $this->registry();
        $css = ( new FontCatalog($registry, new SkinCompiler(null, $registry)) )->face($registry->get('my-font'));

        self::assertSame(
            '@font-face{font-family:\'My Font\';font-style:normal;font-weight:400;font-display:swap'
            . ';src:url("/assets/fonts/studio/my-font/400-normal.woff2") format("woff2")}'
            . "\n",
            $css,
        );
    }

    private function catalog(): FontCatalog
    {
        $registry = $this->registry();

        return new FontCatalog($registry, new SkinCompiler(null, $registry));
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

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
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
