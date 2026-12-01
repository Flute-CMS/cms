<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\TemplateAssets;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;
    use Symfony\Component\Filesystem\Filesystem;

    final class DeclaredBundleTest extends FluteTestCase
    {
        private string $tmp;

        private string $assets;

        protected function setUp(): void
        {
            parent::setUp();

            $this->tmp = sys_get_temp_dir() . '/flute-declared-' . bin2hex(random_bytes(6));
            $this->assets = $this->tmp . '/public/assets/m';
            $GLOBALS['__flute_template_tmp'] = $this->tmp;
            $GLOBALS['__flute_template_log'] = [];
        }

        protected function tearDown(): void
        {
            $GLOBALS['__flute_bundle_enabled'] = false;
            $GLOBALS['__flute_template_tmp'] = null;
            $GLOBALS['__flute_template_log'] = [];
            ( new Filesystem() )->remove($this->tmp);

            parent::tearDown();
        }

        /** @return iterable<string, array{bool}> */
        public static function bundling(): iterable
        {
            yield 'bundled' => [true];
            yield 'per file' => [false];
        }

        #[DataProvider('bundling')]
        public function test_a_checkout_renders_the_declared_sources_in_order(bool $bundled): void
        {
            $this->files([
                'bundles.json' => '{"app": ["js/a.js", "js/b.js"]}',
                'js/a.js' => 'window.__order = ["a"];',
                'js/b.js' => 'window.__order.push("b");',
            ]);

            $html = $this->render(['assets/m/bundles.json#app'], $bundled);

            if ($bundled) {
                self::assertSame(1, substr_count($html, '<script'));
                self::assertStringContainsString('assets/js/bundle/', $html);
            } else {
                self::assertSame(2, substr_count($html, '<script'));
            }
            self::assertSame(['a', 'b'], $this->scriptOrder($html));
            self::assertSame([], $this->bundleErrors());
        }

        #[DataProvider('bundling')]
        public function test_a_package_renders_the_prebuilt_file_its_declaration_names(bool $bundled): void
        {
            $this->files([
                'bundles.json' => '{"app": ["dist/app.js"]}',
                'dist/app.js' => 'window.__order=["a"];window.__order.push("b");',
            ]);

            $html = $this->render(['assets/m/bundles.json#app'], $bundled);

            self::assertSame(1, substr_count($html, '<script'));
            self::assertSame(['a', 'b'], $this->scriptOrder($html));
            self::assertSame([], $this->bundleErrors());
        }

        public function test_a_bundle_with_a_missing_file_is_left_out_and_logged(): void
        {
            $this->files([
                'bundles.json' => '{"app": ["dist/app.js"]}',
                'other.js' => 'window.__order = ["other"];',
            ]);

            $html = $this->render(['assets/m/bundles.json#app', 'assets/m/other.js'], true);

            self::assertSame(['other'], $this->scriptOrder($html));
            self::assertCount(1, $this->bundleErrors());
            self::assertStringContainsString('assets/m/dist/app.js', $this->bundleErrors()[0]);
        }

        public function test_an_undeclared_bundle_renders_nothing_and_is_logged(): void
        {
            $this->files(['bundles.json' => '{"app": ["js/a.js"]}', 'js/a.js' => 'a();']);

            self::assertSame('', $this->render(['assets/m/bundles.json#nope'], true));
            self::assertStringContainsString('#nope is not declared', $this->bundleErrors()[0] ?? '');
        }

        /** @return list<string> */
        private function bundleErrors(): array
        {
            return array_values(array_filter($GLOBALS['__flute_template_log'], static fn(string $message): bool => str_starts_with(
                $message,
                'Bundle ',
            )));
        }

        /** @param array<string, string> $files */
        private function files(array $files): void
        {
            foreach ($files as $path => $contents) {
                ( new Filesystem() )->dumpFile($this->assets . '/' . $path, $contents);
            }
        }

        /** @param list<string> $expressions */
        private function render(array $expressions, bool $bundled): string
        {
            $GLOBALS['__flute_bundle_enabled'] = $bundled;

            return ( new TemplateAssets($this->tmp . '/public/') )->renderAssetGroup($expressions, 'js');
        }

        /** @return list<string> what the rendered scripts push into `window.__order`, run in tag order */
        private function scriptOrder(string $html): array
        {
            preg_match_all('~src="/([^"?]+)~', $html, $sources);
            $code = implode("\n", array_map(
                fn(string $url): string => (string) file_get_contents($this->tmp . '/public/' . $url),
                $sources[1],
            ));
            preg_match_all('/(?:\["|push\(")(\w+)"/', $code, $names);

            return $names[1];
        }
    }
}
