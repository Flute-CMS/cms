<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Exception;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\FileUploader;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;

final class FileUploaderTest extends FluteTestCase
{
    public function test_remove_uploaded_file_does_not_delete_sibling_directory_with_same_prefix(): void
    {
        $base = $this->tempBase();
        $uploads = $base . 'public/assets/uploads';
        $sibling = $base . 'public/assets/uploads_evil';
        mkdir($uploads, 0o777, true);
        mkdir($sibling, 0o777, true);

        $evilFile = $sibling . '/file.txt';
        file_put_contents($evilFile, 'do not delete');

        $this->uploaderForBasePath($base)->removeUploadedFile('assets/uploads_evil/file.txt');

        self::assertFileExists($evilFile);
    }

    public function test_safe_extract_zip_rejects_dangerous_extensions_by_default(): void
    {
        $base = $this->tempBase();
        $zipPath = $base . 'payload.zip';
        $destination = $base . 'extract';
        mkdir($destination, 0o777, true);
        $this->createZip($zipPath, [
            'public/shell.php' => '<?php echo "owned";',
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('ZIP contains dangerous file type.');

        $this->uploader()->safeExtractZip($zipPath, $destination);
    }

    public function test_safe_extract_zip_throws_when_a_file_cannot_be_written(): void
    {
        $base = $this->tempBase();
        $zipPath = $base . 'payload.zip';
        $destination = $base . 'extract';
        mkdir($destination . '/a.txt', 0o777, true);
        $this->createZip($zipPath, ['a.txt' => 'blocked by a directory of the same name']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('ZIP extraction failed: ');

        $this->uploader()->safeExtractZip($zipPath, $destination);
    }

    public function test_safe_extract_zip_leaves_out_the_skipped_entries(): void
    {
        $base = $this->tempBase();
        $zipPath = $base . 'payload.zip';
        $destination = $base . 'extract';
        mkdir($destination, 0o777, true);
        $this->createZip($zipPath, ['config/app.txt' => 'kept', 'database.sql' => 'CREATE TABLE x;']);

        $this->uploader()->safeExtractZip($zipPath, $destination, ['skip_entries' => ['database.sql']]);

        self::assertStringEqualsFile($destination . '/config/app.txt', 'kept');
        self::assertFileDoesNotExist($destination . '/database.sql');
    }

    public function test_inspect_zip_rejects_alternate_php_handlers_and_user_ini(): void
    {
        foreach (['x/shell.php7', 'x/shell.pht', 'x/.user.ini'] as $entry) {
            $zipPath = $this->tempBase() . 'payload.zip';
            $this->createZip($zipPath, [$entry => 'auto_prepend_file=shell.png']);

            try {
                $this->uploader()->inspectZipArchive($zipPath, ['reject_dangerous_extensions' => true]);
                self::fail("{$entry} was accepted");
            } catch (Exception $e) {
                self::assertSame('ZIP contains dangerous file type.', $e->getMessage());
            }
        }
    }

    public function test_inspect_zip_rejects_a_symlink_entry(): void
    {
        $zipPath = $this->tempBase() . 'payload.zip';
        $this->createZip($zipPath, ['icons/rank.png' => '/var/www/config/database.php']);
        $zip = new ZipArchive();
        $zip->open($zipPath);
        $zip->setExternalAttributesName('icons/rank.png', ZipArchive::OPSYS_UNIX, 0o120777 << 16);
        $zip->close();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('ZIP contains a symbolic link.');

        $this->uploader()->inspectZipArchive($zipPath);
    }

    public function test_an_image_gd_cannot_decode_is_not_published(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('GD is not available');
        }
        $base = $this->tempBase();
        mkdir($base, 0o777, true);
        $source = $base . 'in.gif';
        file_put_contents(
            $source,
            'GIF89a' . pack('vv', 10, 10) . "\x80\x00\x00" . '<script>alert(1)</script><?php system($_GET[0]);',
        );

        try {
            $this->uploaderForBasePath($base)->uploadImage(new UploadedFile($source, 'in.gif', null, null, true), 5);
            self::fail('A picture GD cannot decode must be refused.');
        } catch (Exception $e) {
            self::assertSame('Uploaded file is not a valid image.', $e->getMessage());
        }

        self::assertSame([], glob($base . 'public/assets/uploads/*') ?: []);
    }

    public function test_an_animated_webp_gd_cannot_decode_is_still_published(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('GD is not available');
        }
        $base = $this->tempBase();
        mkdir($base, 0o777, true);
        $source = $base . 'in.webp';
        $animated = base64_decode(
            'UklGRoQAAABXRUJQVlA4WAoAAAACAAAAEwAAEwAAQU5JTQYAAAD/////AABBTk1GKAAAAAAAAAAAABMAABMAAGQAAAJWUDhMDwAAAC8TwAQ'
            . 'ABxD9j/4HIqL/AQBBTk1GKAAAAAAAAAAAABMAABMAAGQAAABWUDhMDwAAAC8TwAQABxDR//4HIqL/AQA=',
        );
        file_put_contents($source, $animated);

        $stored = $this->uploaderForBasePath($base)->uploadImage(
            new UploadedFile($source, 'in.webp', null, null, true),
            5,
        );

        self::assertStringEndsWith('.webp', (string) $stored);
        self::assertSame($animated, file_get_contents($base . 'public/' . $stored));

        $tailed = $base . 'tailed.webp';
        file_put_contents(
            $tailed,
            substr_replace($animated, pack('V', strlen($animated) + 15), 4, 4) . '<?php system($_GET[0]);',
        );
        $this->expectExceptionMessage('Uploaded file is not a valid image.');
        $this->uploaderForBasePath($base)->uploadImage(new UploadedFile($tailed, 'in.webp', null, null, true), 5);
    }

    public function test_an_animated_webp_loses_its_exif_and_xmp_and_keeps_its_frames(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('GD is not available');
        }
        $base = $this->tempBase();
        mkdir($base, 0o777, true);
        $source = $base . 'in.webp';
        $frames =
            'QU5JTQYAAAD/////AABBTk1GKAAAAAAAAAAAABMAABMAAGQAAAJWUDhMDwAAAC8TwAQABxD9j/4HIqL/AQBBTk1GKAAAAAAAAAAAABMAABMAAGQ'
            . 'AAABWUDhMDwAAAC8TwAQABxDR//4HIqL/AQ';
        file_put_contents($source, base64_decode(
            'UklGRtQAAABXRUJQVlA4WAoAAAAOAAAAEwAAEwAA'
            . $frames
            . 'BFWElGIgAAAEV4aWYAAEdQUyA1NS43NTU4TiAzNy42MTczRSBpUGhvbmVYTVAgHQAAADx4OnhtcG1ldGE+ZGV2aWNlPC94OnhtcG1ldGE+AA==',
        ));

        $stored = $this->uploaderForBasePath($base)->uploadImage(
            new UploadedFile($source, 'in.webp', null, null, true),
            5,
        );

        $bytes = (string) file_get_contents($base . 'public/' . $stored);
        self::assertSame(base64_decode('UklGRoQAAABXRUJQVlA4WAoAAAACAAAAEwAAEwAA' . $frames . 'A='), $bytes);
        self::assertStringNotContainsString('GPS', $bytes);
        self::assertSame(2, substr_count($bytes, 'ANMF'));
        self::assertSame(strlen($bytes) - 8, ( unpack('V', $bytes, 4) ?: [1 => null] )[1]);
    }

    public function test_inspect_zip_rejects_zip_slip_and_unsupported_extensions(): void
    {
        $base = $this->tempBase();
        $zipPath = $base . 'payload.zip';
        $this->createZip($zipPath, [
            '../evil.txt' => 'escape',
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('ZIP Slip detected.');

        $this->uploader()->inspectZipArchive($zipPath, [
            'allowed_extensions' => ['txt'],
        ]);
    }

    public function test_inspect_zip_accepts_safe_archive_with_allowlist(): void
    {
        $base = $this->tempBase();
        $zipPath = $base . 'payload.zip';
        $this->createZip($zipPath, [
            'docs/readme.txt' => 'safe',
        ]);

        $this->uploader()->inspectZipArchive($zipPath, [
            'allowed_extensions' => ['txt'],
        ]);

        self::addToAssertionCount(1);
    }

    public function test_an_uploaded_zip_stays_on_the_server_for_the_caller_to_unpack(): void
    {
        $base = $this->tempBase();
        $mirrorRoot = $base . 'mirror';
        $storage = new StorageManager([
            'default' => 'mirror',
            'disks' => [
                'mirror' => ['driver' => 'local', 'root' => $mirrorRoot, 'url' => 'http://localhost'],
            ],
        ], $base);
        $uploader = new TestableFileUploader(new Filesystem(), new NullLogger(), $base, $storage);
        $source = $base . 'src.zip';
        $this->createZip($source, ['docs/readme.txt' => 'hello']);

        $relative = $uploader->uploadZip(new UploadedFile($source, 'archive.zip', 'application/zip', null, true), 5);

        self::assertFileExists($base . 'public/' . $relative);
        self::assertFileDoesNotExist($mirrorRoot . '/' . $relative);
    }

    public function test_local_default_disk_does_not_double_write_and_returns_relative_path(): void
    {
        $base = $this->tempBase();
        // Disk named 'local': the legacy path under public/ must stay byte-identical.
        $storage = new StorageManager([
            'default' => 'local',
            'disks' => [
                'local' => ['driver' => 'local', 'root' => $base . 'public', 'url' => 'http://localhost'],
            ],
        ], $base);

        $uploader = new TestableFileUploader(new Filesystem(), new NullLogger(), $base, $storage);

        $source = $base . 'src.zip';
        $this->createZip($source, ['docs/readme.txt' => 'legacy-path']);
        $file = new UploadedFile($source, 'archive.zip', 'application/zip', null, true);

        $relative = $uploader->uploadZip($file, 5);

        self::assertStringStartsWith('assets/uploads/', $relative);
        self::assertFileExists($base . 'public/' . $relative);
    }

    private function uploader(): FileUploader
    {
        return new FileUploader(new Filesystem(), new NullLogger());
    }

    private function uploaderForBasePath(string $basePath): FileUploader
    {
        return new TestableFileUploader(new Filesystem(), new NullLogger(), $basePath);
    }

    private function tempBase(): string
    {
        return str_replace(
            '\\',
            '/',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-upload-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR,
        );
    }

    public function test_an_archive_over_the_total_size_is_refused_before_unpacking(): void
    {
        $base = $this->tempBase();
        mkdir($base . 'extract', 0o777, true);
        $chunk = random_bytes(1024 * 1024);
        $this->createZip($base . 'bomb.zip', ['m/a.bin' => $chunk, 'm/b.bin' => $chunk]);

        try {
            $this->uploaderForBasePath($base)->safeExtractZip($base . 'bomb.zip', $base . 'extract', [
                'max_total_size' => 1024 * 1024,
            ]);
            self::fail('an oversized archive must be refused');
        } catch (Exception $e) {
            self::assertSame('ZIP extracted size exceeds the maximum limit.', $e->getMessage());
            self::assertSame(['.', '..'], scandir($base . 'extract'));
        }
    }

    /**
     * @param array<string, string> $entries
     */
    private function createZip(string $path, array $entries): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
    }
}

final class TestableFileUploader extends FileUploader
{
    public function __construct(
        Filesystem $filesystem,
        NullLogger $logger,
        private readonly string $testBasePath,
        ?StorageManager $storage = null,
    ) {
        parent::__construct($filesystem, $logger, $storage);
    }

    protected function basePath(): string
    {
        return rtrim(str_replace('\\', '/', $this->testBasePath), '/') . '/';
    }
}
