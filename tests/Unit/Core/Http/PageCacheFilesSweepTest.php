<?php

declare(strict_types = 1);

namespace Flute\Core\Kernel {
    use Flute\Tests\Unit\Core\Http\PageCacheDemoModeTest;
    use Flute\Tests\Unit\Core\Http\PageCacheFilesSweepTest;

    // Shared with PageCacheDemoModeTest: whichever file loads first defines the function for both.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return match ($key) {
                'app.demo' => PageCacheDemoModeTest::$demo,
                'cache.directory' => PageCacheFilesSweepTest::$directory,
                default => $default,
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Http {
    use Flute\Core\Kernel\PageCacheFiles;
    use Flute\Core\Kernel\PageCacheStore;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use Symfony\Component\Filesystem\Filesystem;

    final class PageCacheFilesSweepTest extends FluteTestCase
    {
        public static string $directory = '';

        protected function setUp(): void
        {
            self::$directory = sys_get_temp_dir() . '/flute-page-front-' . bin2hex(random_bytes(4));
        }

        protected function tearDown(): void
        {
            ( new Filesystem() )->remove(self::$directory);
        }

        #[RunInSeparateProcess]
        public function test_a_write_removes_copies_past_their_stale_window(): void
        {
            $front = self::$directory . '/page-front';
            PageCacheFiles::write('dead', ['body' => 'x']);
            PageCacheFiles::write('fresh', ['body' => 'x']);
            touch($front . '/dead.bin', time() - ( 2 * PageCacheStore::TTL ) - 1);

            PageCacheFiles::write('next', ['body' => 'x']);

            self::assertFileDoesNotExist($front . '/dead.bin');
            self::assertFileExists($front . '/fresh.bin');
            self::assertFileExists($front . '/next.bin');
        }
    }
}
