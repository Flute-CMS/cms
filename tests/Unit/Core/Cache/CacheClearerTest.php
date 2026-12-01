<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\CacheClearer;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class CacheClearerTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/flute-cache-clearer-' . bin2hex(random_bytes(4));
        foreach (['cache/nested', 'views', 'logs', 'sweep/.!orphan'] as $dir) {
            mkdir($this->root . '/' . $dir, 0o777, true);
        }
        foreach (['cache/a.cache', 'cache/nested/b.cache', 'views/x.php', 'logs/flute.log'] as $file) {
            file_put_contents($this->root . '/' . $file, 'x');
        }
        touch($this->root . '/sweep/.!orphan', time() - 3600);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->root);
        parent::tearDown();
    }

    public function test_plain_clear_empties_caches_and_keeps_logs(): void
    {
        $this->clearer()->removeArtifacts();

        self::assertDirectoryExists($this->root . '/cache');
        self::assertSame([], array_diff((array) scandir($this->root . '/cache'), ['.', '..']));
        self::assertFileDoesNotExist($this->root . '/views/x.php');
        self::assertFileExists($this->root . '/logs/flute.log');
        self::assertDirectoryDoesNotExist($this->root . '/sweep/.!orphan');
    }

    public function test_full_clear_also_drops_logs(): void
    {
        $this->clearer()->removeArtifacts(full: true);

        self::assertFileDoesNotExist($this->root . '/views/x.php');
        self::assertFileDoesNotExist($this->root . '/logs/flute.log');
        self::assertDirectoryExists($this->root . '/logs');
    }

    public function test_a_missing_cache_directory_is_created(): void
    {
        ( new Filesystem() )->remove($this->root . '/cache');

        $this->clearer()->removeArtifacts();

        self::assertDirectoryExists($this->root . '/cache');
    }

    private function clearer(): CacheClearer
    {
        return new CacheClearer([
            'directories' => ['app-cache' => $this->root . '/cache'],
            'globs' => ['blade-views' => $this->root . '/views/*'],
            'fullGlobs' => ['logs' => $this->root . '/logs/*'],
            'sweep' => [$this->root . '/sweep'],
        ]);
    }
}
