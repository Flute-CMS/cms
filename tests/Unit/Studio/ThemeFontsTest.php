<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts {
    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path): string
        {
            return 'http://site.test/' . $path;
        }
    }
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Core\Modules\Studio\Fonts\FontRegistry;
    use Flute\Core\Modules\Studio\Fonts\ThemeFonts;
    use Flute\Tests\Support\FluteTestCase;

    final class ThemeFontsTest extends FluteTestCase
    {
        private string $root;

        protected function setUp(): void
        {
            $this->root = sys_get_temp_dir() . '/flute-theme-fonts-' . bin2hex(random_bytes(4));
            $this->write('public/assets/fonts/geist/geist.css', "@font-face{font-family:'Geist'}");
            $this->write('themes/standard/theme.json', '{"name":"Standard"}');
            $this->write('themes/neon/assets/fonts/inter-400-latin.woff2', 'wOF2-latin');
            $this->write(
                'themes/neon/theme.json',
                (string) json_encode([
                    'name' => 'Neon',
                    'extends' => 'standard',
                    'fonts' => [
                        [
                            'family' => 'Inter',
                            'weight' => '400 800',
                            'unicode-range' => 'U+0000-00FF',
                            'files' => ['inter-400-latin.woff2'],
                        ],
                        ['family' => 'Geist'],
                    ],
                ]),
            );
        }

        protected function tearDown(): void
        {
            exec('rm -rf ' . escapeshellarg($this->root));
        }

        public function test_the_theme_faces_are_served_from_the_site_with_one_stylesheet(): void
        {
            $tag = $this->fonts(['themes/standard/theme.json', 'themes/neon/theme.json'])->tag();
            $sheet = (string) file_get_contents($this->root . '/public/assets/fonts/themes/neon/fonts.css');

            self::assertStringContainsString('assets/fonts/themes/neon/fonts.css?v=', $tag);
            self::assertSame(
                'wOF2-latin',
                file_get_contents($this->root . '/public/assets/fonts/themes/neon/inter-400-latin.woff2'),
            );
            self::assertStringStartsWith('@import url("/assets/fonts/geist/geist.css");', $sheet);
            self::assertStringContainsString(
                "@font-face{font-family:'Inter';font-style:normal;font-weight:400 800;font-display:swap;"
                . 'src:url("/assets/fonts/themes/neon/inter-400-latin.woff2") format("woff2");unicode-range:U+0000-00FF}',
                $sheet,
            );
        }

        public function test_only_a_font_file_that_lies_in_the_theme_is_copied(): void
        {
            $this->write('themes/neon/assets/fonts/shell.php', '<?php echo 1;');
            $this->write('outside/secret.woff2', 'wOF2-secret');
            symlink($this->root . '/outside/secret.woff2', $this->root . '/themes/neon/assets/fonts/linked.woff2');
            $this->write(
                'themes/neon/theme.json',
                (string) json_encode([
                    'name' => 'Neon',
                    'extends' => 'standard',
                    'fonts' => [
                        ['family' => 'Inter', 'files' => ['inter-400-latin.woff2', 'shell.php', 'linked.woff2']],
                    ],
                ]),
            );

            $this->fonts(['themes/standard/theme.json', 'themes/neon/theme.json'])->tag();

            self::assertSame(
                ['fonts.css', 'inter-400-latin.woff2'],
                array_values(array_diff(
                    (array) scandir($this->root . '/public/assets/fonts/themes/neon'),
                    ['.', '..'],
                )),
            );
        }

        public function test_a_theme_that_only_names_a_family_of_the_site_gets_a_sheet_that_imports_it(): void
        {
            $this->write(
                'themes/neon/theme.json',
                (string) json_encode([
                    'name' => 'Neon',
                    'extends' => 'standard',
                    'fonts' => [['family' => 'Geist']],
                ]),
            );

            $tag = $this->fonts(['themes/standard/theme.json', 'themes/neon/theme.json'])->tag();

            self::assertStringContainsString('assets/fonts/themes/neon/fonts.css?v=', $tag);
            self::assertSame(
                '@import url("/assets/fonts/geist/geist.css");',
                trim((string) file_get_contents($this->root . '/public/assets/fonts/themes/neon/fonts.css')),
            );
        }

        public function test_a_hierarchy_without_fonts_links_nothing(): void
        {
            self::assertSame('', $this->fonts(['themes/standard/theme.json'])->tag());
            self::assertDirectoryDoesNotExist($this->root . '/public/assets/fonts/themes');
        }

        /** @param list<string> $manifests */
        private function fonts(array $manifests): ThemeFonts
        {
            $registry = new FontRegistry(
                $this->root . '/public/assets/fonts',
                $this->root . '/user',
                $this->root . '/public/assets/fonts/studio',
                array_map(fn(string $manifest): string => $this->root . '/' . $manifest, $manifests),
            );

            return new ThemeFonts($registry, $this->root . '/public');
        }

        private function write(string $relative, string $contents): void
        {
            $path = $this->root . '/' . $relative;
            @mkdir(dirname($path), 0o775, true);
            file_put_contents($path, $contents);
        }
    }
}
