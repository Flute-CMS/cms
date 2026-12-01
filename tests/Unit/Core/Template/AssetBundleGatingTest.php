<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\TemplateAssets;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\Filesystem\Filesystem;

    final class AssetBundleGatingTest extends FluteTestCase
    {
        private string $tmp;

        protected function setUp(): void
        {
            parent::setUp();

            $this->tmp = sys_get_temp_dir() . '/flute-bundle-' . bin2hex(random_bytes(6));
            $GLOBALS['__flute_template_tmp'] = $this->tmp;
            mkdir($this->tmp . '/public/assets/fixtures', 0o775, true);
            file_put_contents($this->tmp . '/public/assets/fixtures/one.css', '.one { color: #111; }');
            file_put_contents($this->tmp . '/public/assets/fixtures/two.css', '.two { color: #222; }');
            // ~120 bytes each, for the chunking and per-file fallback assertions.
            file_put_contents($this->tmp . '/public/assets/fixtures/a.js', 'window.__a = 1;' . str_repeat('/*a*/', 20));
            file_put_contents($this->tmp . '/public/assets/fixtures/b.js', 'window.__b = 2;' . str_repeat('/*b*/', 20));
            file_put_contents($this->tmp . '/public/assets/fixtures/c.js', 'window.__c = 3;' . str_repeat('/*c*/', 20));
        }

        protected function tearDown(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = false;
            $GLOBALS['__flute_bundle_chunk_max_bytes'] = 0;
            $GLOBALS['__flute_template_tmp'] = null;
            ( new Filesystem() )->remove($this->tmp);

            parent::tearDown();
        }

        private function assets(): TemplateAssets
        {
            return new TemplateAssets($this->tmp . '/public/');
        }

        public function test_disabled_by_default_returns_empty_so_caller_renders_per_file(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = false;
            $assets = $this->assets();

            self::assertFalse($assets->isBundlingEnabled(), 'bundling must default to disabled');

            $tag = $assets->renderBundledTag(['assets/fixtures/one.css', 'assets/fixtures/two.css'], 'css');

            self::assertSame('', $tag, 'disabled bundling must return empty → caller keeps per-file render');

            self::assertDirectoryDoesNotExist(
                $this->tmp . '/public/assets/css',
                'nothing may be written when disabled',
            );
        }

        public function test_enabled_emits_single_bundle_tag_for_local_files(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $assets = $this->assets();

            self::assertTrue($assets->isBundlingEnabled());

            $tag = $assets->renderBundledTag(['assets/fixtures/one.css', 'assets/fixtures/two.css'], 'css');

            // Exactly one stylesheet <link> (preload + stylesheet for the single bundle).
            self::assertStringContainsString('rel="stylesheet"', $tag);
            self::assertSame(1, substr_count($tag, 'rel="stylesheet"'), 'one stylesheet link for the single bundle');
            self::assertStringContainsString('assets/css/bundle/', $tag);
        }

        public function test_bundle_url_is_versioned_by_the_bundle_file_in_the_public_root(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $assets = $this->assets();
            $files = ['assets/fixtures/one.css', 'assets/fixtures/two.css'];

            self::assertSame(1, preg_match(
                '/href="[^"]*?(assets\/css\/bundle\/[^"?]+)/',
                $assets->renderBundledTag($files, 'css'),
                $m,
            ));
            touch($this->tmp . '/public/' . $m[1], 1_000_000_000);
            clearstatcache();

            self::assertStringContainsString('?v=1000000000', $assets->renderBundledTag($files, 'css'));
        }

        public function test_public_root_defaults_to_the_site_public_folder_and_keeps_one_slash(): void
        {
            $root = static fn(?string $given): string => ( new class($given) extends TemplateAssets {
                public function root(): string
                {
                    return $this->publicRoot;
                }
            } )->root();

            self::assertSame(\BASE_PATH . 'public/', $root(null));
            self::assertSame($this->tmp . '/public/', $root($this->tmp . '/public//'));
        }

        public function test_external_urls_are_excluded_from_the_bundle(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $assets = $this->assets();

            // Mix a CDN URL in with the two local files.
            $tag = $assets->renderBundledTag(
                [
                    'https://cdn.example.com/lib.css',
                    'assets/fixtures/one.css',
                    'assets/fixtures/two.css',
                ],
                'css',
            );

            self::assertStringContainsString('assets/css/bundle/', $tag);
            // The CDN host must never leak into the produced tag — only the local bundle is referenced.
            self::assertStringNotContainsString('cdn.example.com', $tag);

            self::assertSame(1, preg_match('/href="([^"?]+)/', $tag, $m));
            $css = (string) file_get_contents($this->tmp . '/public/' . ltrim($m[1], '/'));
            self::assertStringContainsString('.one', $css);
            self::assertStringContainsString('.two', $css);
            self::assertStringNotContainsString('cdn.example.com', $css);
        }

        public function test_render_asset_group_emits_single_script_for_a_run_of_local_js(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $GLOBALS['__flute_bundle_chunk_max_bytes'] = 1_000_000;
            $assets = $this->assets();

            $html = $assets->renderAssetGroup(
                ['assets/fixtures/a.js', 'assets/fixtures/b.js', 'assets/fixtures/c.js'],
                'js',
            );

            self::assertSame(1, substr_count($html, '<script'), 'one <script> for the single bundle of N local JS');
            self::assertStringContainsString('assets/js/bundle/', $html);
            self::assertMatchesRegularExpression('/\?v=\d+/', $html, 'bundle URL keeps ?v=<mtime> cache-busting');
        }

        public function test_asset_group_preserves_the_custom_bundle_tag_and_external_scripts(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $assets = new class($this->tmp . '/public/') extends TemplateAssets {
                public function renderBundledTag(array $expressions, string $type): string
                {
                    return '<custom-bundle>';
                }
            };

            $html = $assets->renderAssetGroup(['assets/fixtures/a.js', 'http://localhost/vendor/lib.js'], 'js');
            self::assertStringStartsWith("<custom-bundle>\n", $html);
            self::assertStringContainsString('vendor/lib.js', $html);
            self::assertStringNotContainsString('fixtures/a.js', $html);
        }

        public function test_render_asset_group_chunks_a_run_when_it_exceeds_the_size_cap(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            // Tiny cap: the run must split, yet still pack files rather than one tag per file.
            $GLOBALS['__flute_bundle_chunk_max_bytes'] = 250;
            $assets = $this->assets();

            $html = $assets->renderAssetGroup(
                ['assets/fixtures/a.js', 'assets/fixtures/b.js', 'assets/fixtures/c.js'],
                'js',
            );

            $scripts = substr_count($html, '<script');
            self::assertGreaterThan(1, $scripts, 'oversized run must split into more than one bundle');
            self::assertLessThan(3, $scripts, 'chunking must still pack files, not emit one tag per file');
        }

        public function test_render_asset_group_per_file_fallback_when_disabled(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = false;
            $assets = $this->assets();

            $html = $assets->renderAssetGroup(
                ['assets/fixtures/a.js', 'assets/fixtures/b.js', 'assets/fixtures/c.js'],
                'js',
            );

            // Disabled → one <script> per file (byte-identical to a sequence of bare @at), and never
            // a bundle artifact.
            self::assertSame(3, substr_count($html, '<script'), 'disabled bundling renders one tag per file');
            self::assertStringNotContainsString('assets/js/bundle/', $html);
        }

        public function test_render_asset_group_bundles_locals_and_skips_unbundleable_entries(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $GLOBALS['__flute_bundle_chunk_max_bytes'] = 1_000_000;
            $assets = $this->assets();

            // A missing local entry is dropped and must neither break the bundle nor leak into it.
            $html = $assets->renderAssetGroup(
                [
                    'assets/fixtures/a.js',
                    'assets/fixtures/does-not-exist.js',
                    'assets/fixtures/b.js',
                ],
                'js',
            );

            self::assertStringContainsString('assets/js/bundle/', $html);
            self::assertSame(
                1,
                substr_count($html, '<script'),
                'real locals fold into one bundle; missing entry dropped',
            );

            // The bundle artifact must contain the two real local files.
            self::assertSame(1, preg_match('#src="([^"?]*assets/js/bundle/[^"?]+)#', $html, $m));
            $js = (string) file_get_contents($this->tmp . '/public/' . ltrim($m[1], '/'));
            self::assertStringContainsString('__a', $js);
            self::assertStringContainsString('__b', $js);
        }

        public function test_render_asset_group_passes_through_same_origin_url_alongside_bundle(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = true;
            $GLOBALS['__flute_bundle_chunk_max_bytes'] = 1_000_000;
            $assets = $this->assets();

            // Same-origin URLs skip the bundle but are re-emitted per file, never dropped.
            $html = $assets->renderAssetGroup(
                [
                    'http://localhost/vendor/lib.js',
                    'assets/fixtures/a.js',
                    'assets/fixtures/b.js',
                ],
                'js',
            );

            self::assertStringContainsString('assets/js/bundle/', $html);
            self::assertStringContainsString('vendor/lib.js', $html, 'URL entry must be re-emitted, not dropped');
            self::assertSame(2, substr_count($html, '<script'), 'one bundle <script> + one passthrough <script>');
        }
    }
}
