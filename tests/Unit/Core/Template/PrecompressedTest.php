<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Precompressed;
use PHPUnit\Framework\TestCase;

final class PrecompressedTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-precompressed-' . bin2hex(random_bytes(4));
        mkdir($this->dir);

        $probe = $this->dir . '/probe.css';
        Precompressed::write($probe, $this->sheet('probe'));
        if (!is_file($probe . '.br')) {
            self::markTestSkipped('No brotli extension or binary here.');
        }
    }

    protected function tearDown(): void
    {
        Precompressed::flush();
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function test_a_deferred_copy_is_written_on_flush_from_the_file_on_disk(): void
    {
        $path = $this->dir . '/sheet.css';
        file_put_contents($path, $this->sheet('first'));
        file_put_contents($path . '.br', 'the copy of an earlier build');

        Precompressed::defer();
        Precompressed::write($path, $this->sheet('first'));
        self::assertFileDoesNotExist($path . '.br');

        file_put_contents($path, $this->sheet('second, rebuilt before the flush'));
        Precompressed::flush();

        $probe = $this->dir . '/expected.css';
        Precompressed::write($probe, $this->sheet('second, rebuilt before the flush'));
        self::assertFileEquals($probe . '.br', $path . '.br');
    }

    public function test_after_a_flush_copies_are_written_at_once_again(): void
    {
        Precompressed::defer();
        Precompressed::flush();

        $path = $this->dir . '/late.css';
        Precompressed::write($path, $this->sheet('late'));

        self::assertFileExists($path . '.br');
    }

    private function sheet(string $mark): string
    {
        return '/* ' . $mark . ' */' . str_repeat('.card{color:red;padding:4px}', 60);
    }
}
