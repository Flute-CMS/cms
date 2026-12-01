<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services {
    // Namespace-local stand-in: the unit bootstrap does not load app/Helpers; points storage at a temp dir.
    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            $base = $GLOBALS['__flute_sources_base'] ?? null;

            return is_string($base) ? $base . '/' . ltrim($path, '/') : \path($path);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Translation {
    use Flute\Core\Modules\Translation\Services\TranslationCache;
    use Flute\Core\Modules\Translation\Services\TranslationFilesystem;
    use Flute\Tests\Support\FluteTestCase;

    final class TranslationSourcesManifestTest extends FluteTestCase
    {
        private string $dir;

        protected function setUp(): void
        {
            parent::setUp();
            $this->dir = sys_get_temp_dir() . '/flute-sources-' . bin2hex(random_bytes(4));
            mkdir($this->dir . '/lang/ru', 0o777, true);
            $GLOBALS['__flute_sources_base'] = $this->dir;
        }

        /** The catalogue directory follows the suite's own setting, as the service does. */
        private function manifest(): string
        {
            return (
                $this->dir . '/' . ( getenv('TRANSLATIONS_DIRECTORY') ?: 'storage/app/translations' ) . '/sources.php'
            );
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['__flute_sources_base']);
            @unlink($this->manifest());
            @unlink($this->manifest() . '.checked');
            @rmdir(dirname($this->manifest()));
            @rmdir($this->dir . '/storage/app');
            @rmdir($this->dir . '/storage');
            @rmdir($this->dir . '/lang/ru');
            @rmdir($this->dir . '/lang');
            @rmdir($this->dir);
            parent::tearDown();
        }

        public function test_manifest_is_reused_until_a_stamped_directory_changes(): void
        {
            $cache = new TranslationCache(new TranslationFilesystem(), 30);
            $locale = $this->dir . '/lang/ru';
            $builds = 0;
            $build = static function () use (&$builds, $locale): array {
                $builds++;
                clearstatcache();

                return ['stamp' => [$locale => (int) filemtime($locale)], 'dirs' => [$locale => []], 'core' => []];
            };

            $this->assertSame([$locale => []], $cache->sources($build)['dirs']);
            touch($this->manifest(), $written = time() - 300);
            clearstatcache();
            $cache->sources($build);
            $this->assertSame(1, $builds, 'a fresh manifest is read from disk, not rebuilt');

            touch($locale, time() + 10);
            clearstatcache();
            $cache->sources($build);
            $this->assertSame(1, $builds, 'compared with the disk moments ago: taken as it is');
            $this->assertTrue($cache->trusted());

            $this->assertSame(
                $written,
                filemtime($this->manifest()),
                'a comparison leaves the manifest file as it was',
            );

            touch($this->manifest() . '.checked', time() - 60);
            clearstatcache();
            $cache->sources($build);
            $this->assertSame(2, $builds, 'a file added to a locale directory rebuilds it');

            $cache->flushAll([]);
            $this->assertFileDoesNotExist($this->manifest());
        }
    }
}
