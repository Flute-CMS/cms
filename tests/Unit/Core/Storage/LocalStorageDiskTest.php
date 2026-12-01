<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Core\Storage\LocalStorageDisk;
use Flute\Tests\Support\FluteTestCase;

final class LocalStorageDiskTest extends FluteTestCase
{
    private string $root;

    private LocalStorageDisk $disk;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute_storage_' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o775, true);
        $this->disk = new LocalStorageDisk($this->root, 'https://cdn.test');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $this->removeDir($this->root);
        }
    }

    public function test_put_get_exists_delete_round_trip(): void
    {
        $path = 'assets/uploads/sample.txt';

        self::assertFalse($this->disk->exists($path));
        self::assertTrue($this->disk->put($path, 'hello-world'));
        self::assertTrue($this->disk->exists($path));
        self::assertSame('hello-world', $this->disk->get($path));
        self::assertFileExists($this->root . '/assets/uploads/sample.txt');

        self::assertTrue($this->disk->delete($path));
        self::assertFalse($this->disk->exists($path));
        self::assertNull($this->disk->get($path));
    }

    public function test_delete_missing_is_idempotent(): void
    {
        self::assertTrue($this->disk->delete('nope/missing.bin'));
    }

    public function test_url_uses_prefix_and_relative_path(): void
    {
        self::assertSame('https://cdn.test/assets/uploads/x.png', $this->disk->url('assets/uploads/x.png'));
        self::assertSame('https://cdn.test/assets/uploads/x.png', $this->disk->url('/assets/uploads/x.png'));
    }

    public function test_stream_round_trip(): void
    {
        $src = fopen('php://temp', 'r+');
        fwrite($src, 'streamed-bytes');
        rewind($src);

        self::assertTrue($this->disk->writeStream('a/b/c.bin', $src));
        fclose($src);

        $read = $this->disk->readStream('a/b/c.bin');
        self::assertIsResource($read);
        self::assertSame('streamed-bytes', stream_get_contents($read));
        fclose($read);
    }

    public function test_path_traversal_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->disk->put('../escape.txt', 'nope');
    }

    private function removeDir(string $dir): void
    {
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
