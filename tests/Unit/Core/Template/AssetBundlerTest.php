<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\AssetBundler;
    use Flute\Tests\Support\FluteTestCase;

    final class AssetBundlerTest extends FluteTestCase
    {
        private string $workDir;

        private string $publicDir;

        protected function setUp(): void
        {
            parent::setUp();

            $this->workDir = sys_get_temp_dir() . '/flute_bundler_' . bin2hex(random_bytes(6));
            $this->publicDir = $this->workDir . '/public';
            @mkdir($this->publicDir, 0o775, true);
        }

        protected function tearDown(): void
        {
            $this->rrmdir($this->workDir);
            parent::tearDown();
        }

        public function test_concatenates_and_minifies_css_files_to_one_hashed_bundle(): void
        {
            $a = $this->writeFile('a.css', ".a {\n    color: #ffffff;\n}\n");
            $b = $this->writeFile('b.css', ".b {\n    color: #000000;\n}\n");

            $bundler = new AssetBundler(true, $this->publicDir);
            $relative = $bundler->bundleCss([$a, $b]);

            self::assertIsString($relative);
            self::assertStringStartsWith('assets/css/bundle/', $relative);
            self::assertStringEndsWith('.css', $relative);

            $full = $this->publicDir . '/' . $relative;
            self::assertFileExists($full);

            $css = (string) file_get_contents($full);

            // Both inputs present in the single bundle…
            self::assertStringContainsString('.a', $css);
            self::assertStringContainsString('.b', $css);
            // …and minified (no indentation / pretty whitespace from the sources).
            self::assertStringNotContainsString('    color', $css);

            // Exactly one bundle file written.
            self::assertCount(1, glob($this->publicDir . '/assets/css/bundle/*.css') ?: []);
        }

        public function test_a_relative_url_still_names_the_file_beside_its_stylesheet(): void
        {
            @mkdir($this->publicDir . '/assets/fonts/x', 0o775, true);
            $sheet = $this->publicDir . '/assets/fonts/x/x.css';
            file_put_contents(
                $sheet,
                "@font-face{src:url('X.woff2')}.a{background:url(img/a.png)}.b{background:url(/abs.png)}"
                . '.c{background:url(data:image/png;base64,AA)}.d{background:url("https://cdn.test/d.png")}',
            );

            $relative = (string) ( new AssetBundler(false, $this->publicDir) )->bundleCss([$sheet]);
            $css = (string) file_get_contents($this->publicDir . '/' . $relative);

            self::assertStringContainsString("url('../../../assets/fonts/x/X.woff2')", $css);
            self::assertStringContainsString('url(../../../assets/fonts/x/img/a.png)', $css);
            self::assertStringContainsString('url(/abs.png)', $css);
            self::assertStringContainsString('url(data:image/png;base64,AA)', $css);
            self::assertStringContainsString('url("https://cdn.test/d.png")', $css);
        }

        public function test_identical_inputs_reuse_bundle_without_rebuild(): void
        {
            $a = $this->writeFile('a.css', '.a { color: red; }');
            $b = $this->writeFile('b.css', '.b { color: blue; }');

            $bundler = new AssetBundler(true, $this->publicDir);

            $first = $bundler->bundleCss([$a, $b]);
            self::assertIsString($first);

            $full = $this->publicDir . '/' . $first;
            $mtimeBefore = filemtime($full);
            $inodeBefore = @fileinode($full);

            // Second call with identical inputs must hit the existing bundle (no rewrite).
            clearstatcache();
            $second = $bundler->bundleCss([$a, $b]);

            self::assertSame($first, $second, 'identical inputs must map to the same bundle path');
            clearstatcache();
            self::assertSame($mtimeBefore, filemtime($full), 'bundle must not be rebuilt');
            self::assertSame($inodeBefore, @fileinode($full), 'bundle file must be reused, not replaced');
            self::assertCount(1, glob($this->publicDir . '/assets/css/bundle/*.css') ?: []);
        }

        public function test_changed_input_set_produces_a_new_hashed_bundle(): void
        {
            $a = $this->writeFile('a.css', '.a { color: red; }');
            $b = $this->writeFile('b.css', '.b { color: blue; }');

            $bundler = new AssetBundler(true, $this->publicDir);

            $one = $bundler->bundleCss([$a]);
            $two = $bundler->bundleCss([$a, $b]);

            self::assertIsString($one);
            self::assertIsString($two);
            self::assertNotSame($one, $two, 'a different ordered input set must hash to a different bundle');
            self::assertCount(2, glob($this->publicDir . '/assets/css/bundle/*.css') ?: []);
        }

        public function test_order_affects_hash(): void
        {
            $a = $this->writeFile('a.css', '.a { color: red; }');
            $b = $this->writeFile('b.css', '.b { color: blue; }');

            $bundler = new AssetBundler(true, $this->publicDir);

            $ab = $bundler->bundleCss([$a, $b]);
            $ba = $bundler->bundleCss([$b, $a]);

            self::assertNotSame($ab, $ba, 'CSS cascade order is load-bearing → order changes the hash');
        }

        public function test_bundles_js_files(): void
        {
            $a = $this->writeFile('a.js', 'var a = 1');
            $b = $this->writeFile('b.js', 'var b = 2');

            $bundler = new AssetBundler(true, $this->publicDir);
            $relative = $bundler->bundleJs([$a, $b]);

            self::assertIsString($relative);
            self::assertStringStartsWith('assets/js/bundle/', $relative);
            self::assertStringEndsWith('.js', $relative);

            $js = (string) file_get_contents($this->publicDir . '/' . $relative);
            self::assertStringContainsString('a=1', $js);
            self::assertStringContainsString('b=2', $js);
        }

        public function test_missing_files_filtered_and_empty_set_returns_null(): void
        {
            $bundler = new AssetBundler(true, $this->publicDir);

            self::assertNull($bundler->bundleCss([]));
            self::assertNull($bundler->bundleCss([$this->publicDir . '/nope.css']));

            // A mix: only the existing file is bundled.
            $a = $this->writeFile('a.css', '.a { color: red; }');
            $relative = $bundler->bundleCss([$this->publicDir . '/nope.css', $a]);
            self::assertIsString($relative);
        }

        private function writeFile(string $name, string $content): string
        {
            $path = $this->workDir . '/' . $name;
            file_put_contents($path, $content);

            return $path;
        }

        private function rrmdir(string $dir): void
        {
            if (!is_dir($dir)) {
                return;
            }

            $items = scandir($dir) ?: [];
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                $path = $dir . '/' . $item;
                is_dir($path) ? $this->rrmdir($path) : @unlink($path);
            }

            @rmdir($dir);
        }
    }
}
