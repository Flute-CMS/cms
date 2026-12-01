<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Exception;
use Flute\Core\Support\FileUploader;
use Flute\Core\Support\Media\ImagePixels;
use Flute\Core\Support\WebP;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Decoders allocate by declared size, not file weight: the pixel limit is read from the header before any decode.
 */
final class ImagePixelLimitTest extends FluteTestCase
{
    private string $dir;

    public static function setUpBeforeClass(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/flute-pixels-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->dir);

        parent::tearDown();
    }

    public function test_the_header_decides_bomb_refused_large_photo_allowed(): void
    {
        self::assertSame(40_000_000, ImagePixels::limit());
        self::assertSame(400_000_000, ImagePixels::of($this->png(20000, 20000)));
        self::assertFalse(ImagePixels::fits($this->png(20000, 20000)));
        self::assertTrue(ImagePixels::fits($this->png(6000, 4000)), 'a 24 MP photograph is an ordinary upload');
        self::assertFalse(ImagePixels::fits(__FILE__), 'not an image: nothing to decode');
    }

    public function test_bytes_in_memory_are_gated_by_their_header_too(): void
    {
        self::assertFalse(ImagePixels::fitsBytes((string) file_get_contents($this->png(20000, 20000))));
        self::assertTrue(ImagePixels::fitsBytes((string) file_get_contents($this->png(6000, 4000))));
        self::assertFalse(ImagePixels::fitsBytes('not an image'));
    }

    public function test_an_upload_declaring_too_many_pixels_is_refused_before_it_is_decoded(): void
    {
        $bomb = $this->png(20000, 20000);
        self::assertLessThan(100_000, filesize($bomb), 'the bomb weighs nothing');
        $before = memory_get_peak_usage(true);

        try {
            ( new FileUploader(new Filesystem(), new NullLogger()) )->sanitizeImage(
                new UploadedFile($bomb, 'photo.png', null, null, true),
                5,
            );
            self::fail('The bomb must be refused.');
        } catch (Exception $e) {
            self::assertStringContainsString('image_pixels', $e->getMessage());
        }

        // Decoded, the bomb takes over a gigabyte; the margin is for classes the call loads for the first time.
        self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage(true) - $before);
    }

    public function test_webp_conversion_does_not_decode_a_bomb_either(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('more pixels');

        WebP::convert($this->png(20000, 20000), $this->dir . '/out.webp');
    }

    /** A one-bit PNG whose rows are all zero: valid, a few kilobytes for any size. */
    private function png(int $width, int $height): string
    {
        $chunk = static fn(string $type, string $data): string => (
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data))
        );

        $deflate = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $row = str_repeat("\0", 1 + intdiv($width + 7, 8));
        $data = '';
        for ($y = 0; $y < $height; $y++) {
            $data .= deflate_add($deflate, $row, ZLIB_NO_FLUSH);
        }
        $data .= deflate_add($deflate, '', ZLIB_FINISH);

        $path = $this->dir . "/{$width}x{$height}.png";
        file_put_contents(
            $path,
            "\x89PNG\r\n\x1a\n"
                . $chunk('IHDR', pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0))
                . $chunk('IDAT', $data)
                . $chunk('IEND', ''),
        );

        return $path;
    }
}
