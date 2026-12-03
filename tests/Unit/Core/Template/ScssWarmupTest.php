<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\TemplateAssets;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\Filesystem\Filesystem;

    final class ScssWarmupTest extends FluteTestCase
    {
        public function test_warm_scss_bundle_populates_live_and_last_good_cache(): void
        {
            $tmp = sys_get_temp_dir() . '/flute-warmup-' . bin2hex(random_bytes(6));
            $GLOBALS['__flute_template_tmp'] = $tmp;
            mkdir($tmp . '/public/assets/fixtures', 0o775, true);
            file_put_contents(
                $tmp . '/public/assets/fixtures/probe.scss',
                ".warmup-probe { color: #abc; .nested { display: block; } }\n",
            );

            try {
                $warmed = ( new TemplateAssets($tmp . '/public/') )->warmScssBundle('assets/fixtures/probe.scss');

                self::assertTrue($warmed, 'warmScssBundle should report a usable cached artifact');

                $live = glob($tmp . '/public/assets/css/cache/main/*.css') ?: [];
                $stale = glob($tmp . '/public/assets/css/cache_stale/main/*.css') ?: [];

                self::assertCount(1, $live, 'exactly one live SCSS cache file should be written');
                self::assertCount(1, $stale, 'exactly one last-good (stale) SCSS cache file should be written');
                // Same cache key => same basename in both dirs (last-good mirrors live).
                self::assertSame(basename($live[0]), basename($stale[0]));
                self::assertStringContainsString('.warmup-probe', (string) file_get_contents($live[0]));
                self::assertSame(file_get_contents($live[0]), file_get_contents($stale[0]));
            } finally {
                $GLOBALS['__flute_template_tmp'] = null;
                ( new Filesystem() )->remove($tmp);
            }
        }

        public function test_warm_scss_bundle_is_inert_for_missing_source(): void
        {
            $assets = new TemplateAssets();

            self::assertFalse($assets->warmScssBundle('Themes/standard/assets/sass/__does_not_exist__.scss'));
        }

        public function test_registering_the_same_file_or_path_again_changes_nothing(): void
        {
            $assets = new TemplateAssets();
            $file = self::projectPath('app/Core/Template/Resources/sass/_mixins.scss');

            // A provider under a resident worker registers on every request it serves.
            for ($i = 0; $i < 3; $i++) {
                $assets->addScssFile($file, 'main');
                $assets->addImportPath(dirname($file), 'admin');
            }

            $read = static fn(string $name): array => ( new \ReflectionProperty(
                TemplateAssets::class,
                $name,
            ) )->getValue($assets);

            self::assertSame([$file], $read('additionalScssFiles')['main']);
            self::assertSame([dirname($file)], $read('importPaths')['admin']);
            self::assertNotContains(dirname($file), $read('importPaths')['main'], 'an admin path is not a site path');
        }
    }
}
