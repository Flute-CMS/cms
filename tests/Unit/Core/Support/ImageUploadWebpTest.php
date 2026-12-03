<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns\Uploads {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return $key === 'app.convert_to_webp' ? true : $default;
        }
    }
}

namespace Flute\Tests\Unit\Core\Support {
    use Flute\Core\Support\FileUploader;
    use Flute\Tests\Support\FluteTestCase;
    use Psr\Log\NullLogger;
    use Symfony\Component\Filesystem\Filesystem;
    use Symfony\Component\HttpFoundation\File\UploadedFile;

    final class ImageUploadWebpTest extends FluteTestCase
    {
        public function test_png_goes_straight_to_webp_and_leaves_the_appended_payload_behind(): void
        {
            if (!function_exists('imagewebp')) {
                self::markTestSkipped('GD without WebP');
            }

            $base = sys_get_temp_dir() . '/flute-webp-' . bin2hex(random_bytes(4)) . '/';
            mkdir($base);

            $source = $base . 'in.png';
            imagepng(imagecreatetruecolor(40, 20), $source);
            file_put_contents($source, '<?php system($_GET[0]);', FILE_APPEND);

            $uploader = new class(new Filesystem(), new NullLogger(), $base) extends FileUploader {
                public function __construct(
                    Filesystem $filesystem,
                    NullLogger $logger,
                    private readonly string $base,
                ) {
                    parent::__construct($filesystem, $logger);
                }

                protected function basePath(): string
                {
                    return $this->base;
                }
            };

            $relative = $uploader->uploadImage(new UploadedFile($source, 'in.png', null, null, true), 5);

            self::assertStringEndsWith('.webp', (string) $relative);
            self::assertFileDoesNotExist($source);
            $bytes = (string) file_get_contents($base . 'public/' . $relative);
            self::assertStringNotContainsString('<?php', $bytes);
            self::assertSame([40, 20], array_slice((array) getimagesizefromstring($bytes), 0, 2));

            ( new Filesystem() )->remove($base);
        }
    }
}
