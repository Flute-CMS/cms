<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\Media\ImageVariants;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Storage\MemoryDisk;
use Symfony\Component\Filesystem\Filesystem;

final class ImageVariantsTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            self::markTestSkipped('GD is needed to draw the test picture');
        }

        $this->dir = sys_get_temp_dir() . '/flute-variants-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/assets/img/maps', 0o755, true);
        ImageVariants::$public = $this->dir;
        ImageVariants::$formats = null;
        ImageVariants::forget();
        SWRQueue::flush();
    }

    protected function tearDown(): void
    {
        ImageVariants::$public = null;
        ImageVariants::$files = null;
        ImageVariants::$formats = null;
        ImageVariants::forget();
        SWRQueue::flush();
        ( new Filesystem() )->remove($this->dir);

        parent::tearDown();
    }

    public function test_copies_are_made_only_at_the_fixed_widths_below_the_original(): void
    {
        self::assertSame([], ImageVariants::targets(120), 'a picture smaller than the smallest copy is left alone');
        self::assertSame([160, 360, 640], ImageVariants::targets(640));
        self::assertSame([160, 360, 720, 1000], ImageVariants::targets(1000));
        self::assertSame(
            [160, 360, 720, 1080, 1600],
            ImageVariants::targets(4000),
            'never larger than the largest step',
        );

        ImageVariants::$formats = ['webp'];
        $this->png('assets/img/maps/de.png', 1000, 340);
        $written = ImageVariants::make('assets/img/maps/de.png');

        $widths = array_map(static fn(string $f) => (int) preg_replace('/\A.*-(\d+)\.webp\z/', '$1', $f), $written);
        self::assertSame([160, 360, 720, 1000], $widths);
        foreach ($written as $i => $file) {
            self::assertStringStartsWith(ImageVariants::DIR, $file);
            self::assertSame($widths[$i], ( getimagesize($this->dir . '/' . $file) ?: [0] )[0]);
        }
        self::assertSame([], ImageVariants::make('assets/img/maps/de.png'), 'made once');
    }

    public function test_the_page_gets_the_original_until_the_copies_exist_then_a_srcset(): void
    {
        ImageVariants::$formats = ['webp'];
        $this->png('assets/img/maps/de.png', 800, 450);

        $first = ImageVariants::of('/assets/img/maps/de.png?v=1');
        self::assertNotNull($first);
        self::assertSame([800, 450], [$first['width'], $first['height']]);
        self::assertSame([], $first['srcset']);
        self::assertTrue(SWRQueue::hasTasks(), 'the copies are queued for after the response');

        ImageVariants::make('assets/img/maps/de.png');
        $then = ImageVariants::of('assets/img/maps/de.png');
        self::assertNotNull($then);
        self::assertMatchesRegularExpression(
            '#\A\S+-160\.webp\?v=\d+ 160w, \S+-360\.webp\?v=\d+ 360w, \S+-720\.webp\?v=\d+ 720w, \S+-800\.webp\?v=\d+ 800w\z#',
            $then['srcset']['image/webp'],
        );
    }

    public function test_an_edited_original_gets_new_copies(): void
    {
        ImageVariants::$formats = ['webp'];
        $this->png('assets/img/maps/de.png', 400, 200);
        $old = ImageVariants::make('assets/img/maps/de.png');

        touch($this->dir . '/assets/img/maps/de.png', time() + 60);
        ImageVariants::forget();

        self::assertSame([], array_intersect($old, ImageVariants::make('assets/img/maps/de.png')));
    }

    public function test_nothing_outside_the_sites_assets_is_resized(): void
    {
        $this->png('assets/img/maps/de.png', 400, 200);
        $this->png('secret.png', 400, 200);
        $this->png('assets/img/cache/x.png', 400, 200);
        file_put_contents($this->dir . '/assets/img/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        self::assertSame('assets/img/maps/de.png', ImageVariants::path('assets/img/maps/de.png'));
        foreach ([
            'assets/img/../../secret.png',
            'secret.png',
            '/etc/passwd',
            'assets/img/cache/x.png',
            'assets/img/logo.svg',
            'assets/img/missing.png',
            'https://elsewhere.example/assets/img/maps/de.png',
            '//elsewhere.example/assets/img/maps/de.png',
        ] as $foreign) {
            self::assertNull(ImageVariants::path($foreign), $foreign);
            self::assertNull(ImageVariants::of($foreign), $foreign);
            self::assertSame([], ImageVariants::make($foreign), $foreign);
        }
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_without_an_image_library_the_original_is_served_as_is(): void
    {
        ImageVariants::$formats = [];
        $this->png('assets/img/maps/de.png', 1000, 340);

        $picture = ImageVariants::of('assets/img/maps/de.png');

        self::assertNotNull($picture);
        self::assertStringContainsString('/assets/img/maps/de.png?v=', $picture['src']);
        self::assertSame([1000, 340, []], [$picture['width'], $picture['height'], $picture['srcset']]);
        self::assertSame([], ImageVariants::make('assets/img/maps/de.png'));
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_a_picture_that_cannot_be_decoded_is_not_tried_again(): void
    {
        ImageVariants::$formats = ['webp'];
        // A PNG header declaring 1000 × 400 over a body no decoder accepts.
        $file = $this->dir . '/assets/img/maps/broken.png';
        file_put_contents(
            $file,
            "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\x03\xe8\0\0\x01\x90\x08\x02\0\0\0" . str_repeat("\0", 64),
        );

        self::assertSame([], ImageVariants::make('assets/img/maps/broken.png'));
        SWRQueue::flush();
        ImageVariants::of('assets/img/maps/broken.png');
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_a_picture_on_the_remote_disk_gets_its_copies_there(): void
    {
        ImageVariants::$formats = ['webp'];
        $disk = new MemoryDisk();
        ImageVariants::$files = new PublicFiles(new StorageManager(['default' => 'memory'], $this->dir . '/', null, [
            'memory' => $disk,
        ]), $this->dir . '/');
        $path = 'assets/uploads/' . bin2hex(random_bytes(16)) . '.png';
        $this->png($path, 500, 250);
        $disk->put($path, (string) file_get_contents($this->dir . '/' . $path));
        unlink($this->dir . '/' . $path);

        $first = ImageVariants::of('https://bucket.test/' . $path);
        self::assertNotNull($first);
        self::assertSame([500, 250], [$first['width'], $first['height']]);
        self::assertStringStartsWith('https://bucket.test/' . $path . '?v=', $first['src']);
        self::assertTrue(SWRQueue::hasTasks());

        $written = ImageVariants::make($path);
        self::assertCount(3, $written);
        foreach ($written as $name) {
            self::assertTrue($disk->exists($name));
            self::assertFileDoesNotExist($this->dir . '/' . $name);
        }

        SWRQueue::flush();
        $then = ImageVariants::of($path);
        self::assertStringStartsWith(
            'https://bucket.test/' . ImageVariants::DIR,
            (string) $then['srcset']['image/webp'],
        );
        self::assertStringContainsString(' 500w', (string) $then['srcset']['image/webp']);
        self::assertFalse(SWRQueue::hasTasks());

        ImageVariants::delete($path);
        foreach ($written as $name) {
            self::assertFalse($disk->exists($name));
        }
    }

    public function test_deleting_a_picture_takes_its_local_copies_along(): void
    {
        ImageVariants::$formats = ['webp'];
        $this->png('assets/img/maps/gone.png', 500, 250);
        $written = ImageVariants::make('assets/img/maps/gone.png');
        self::assertNotSame([], $written);
        $this->png('assets/img/maps/kept.png', 500, 250);
        $kept = ImageVariants::make('assets/img/maps/kept.png');

        ImageVariants::delete('assets/img/maps/gone.png');

        foreach ($written as $name) {
            self::assertFileDoesNotExist($this->dir . '/' . $name);
        }
        foreach ($kept as $name) {
            self::assertFileExists($this->dir . '/' . $name);
        }
    }

    private function png(string $path, int $width, int $height): void
    {
        $file = $this->dir . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o755, true);
        }
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 90, 160));
        imagepng($image, $file);
        imagedestroy($image);
    }
}
