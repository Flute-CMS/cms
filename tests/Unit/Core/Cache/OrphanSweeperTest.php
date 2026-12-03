<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\OrphanSweeper;
use Flute\Tests\Support\FluteTestCase;

final class OrphanSweeperTest extends FluteTestCase
{
    public function test_sweep_removes_only_old_orphan_directories(): void
    {
        $parent = $this->tempDir();
        $old = $parent . DIRECTORY_SEPARATOR . '.!old';
        $recent = $parent . DIRECTORY_SEPARATOR . '.!recent';
        $normal = $parent . DIRECTORY_SEPARATOR . 'normal';
        mkdir($old, 0o777, true);
        mkdir($recent, 0o777, true);
        mkdir($normal, 0o777, true);
        file_put_contents($old . DIRECTORY_SEPARATOR . 'payload.txt', 'old');
        file_put_contents($recent . DIRECTORY_SEPARATOR . 'payload.txt', 'recent');
        touch($old, time() - 7200);
        touch($recent, time());

        try {
            self::assertSame(1, OrphanSweeper::sweep($parent, 3600));

            self::assertDirectoryDoesNotExist($old);
            self::assertDirectoryExists($recent);
            self::assertDirectoryExists($normal);
        } finally {
            $this->removeTree($parent);
        }
    }

    public function test_sweep_unlinks_orphan_symlink_without_deleting_target(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Creating directory symlinks on Windows usually requires elevated privileges.');
        }

        $parent = $this->tempDir();
        $target = $this->tempDir();
        $link = $parent . DIRECTORY_SEPARATOR . '.!link';
        mkdir($target . DIRECTORY_SEPARATOR . 'nested', 0o777, true);
        file_put_contents($target . DIRECTORY_SEPARATOR . 'nested' . DIRECTORY_SEPARATOR . 'payload.txt', 'target');
        if (!@symlink($target, $link)) {
            $this->removeTree($parent);
            $this->removeTree($target);
            self::markTestSkipped('Directory symlink creation is unavailable.');
        }
        touch($link, time() - 7200);

        try {
            self::assertSame(1, OrphanSweeper::sweep($parent, 3600));

            self::assertFalse(is_link($link));
            self::assertFileExists($target . DIRECTORY_SEPARATOR . 'nested' . DIRECTORY_SEPARATOR . 'payload.txt');
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            $this->removeTree($parent);
            $this->removeTree($target);
        }
    }

    public function test_missing_parent_is_noop(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-orphan-missing-' . bin2hex(random_bytes(6));

        self::assertSame(0, OrphanSweeper::sweep($missing, 0));
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-orphan-' . bin2hex(random_bytes(6));
        mkdir($dir, 0o777, true);

        return $dir;
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        $entries = scandir($path);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }

        @rmdir($path);
    }
}
