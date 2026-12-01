<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Exception;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\FileUploader;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PrivateFilesTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir() . '/flute-private-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'public', 0o777, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
        parent::tearDown();
    }

    /** The module's controller: it decides who reads, the core only sends. */
    public function test_a_modules_controller_stores_and_hands_out_its_own_file(): void
    {
        $files = $this->files();
        $files->store($this->upload('report.pdf', "%PDF-1.4\nbody"), 'tickets/7/a1b2', 5);

        $mayRead = static fn(int $viewer): bool => $viewer === 42;
        $download = static fn(int $viewer): Response => $mayRead($viewer)
            ? $files->respond('tickets/7/a1b2', 'Отчёт "март".pdf')
            : new Response('', 403);

        self::assertSame(403, $download(7)->getStatusCode());
        $response = $download(42);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame("%PDF-1.4\nbody", $this->body($response));
        self::assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('13', $response->headers->get('Content-Length'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment; filename="', $disposition);
        self::assertStringContainsString("filename*=utf-8''", $disposition);
        self::assertStringNotContainsString('"март"', $disposition, 'a quote in the name cannot end the header value');

        self::assertFileExists($this->base . 'storage/app/private/tickets/7/a1b2');
        self::assertSame([], glob($this->base . 'public/*'), 'nothing lands under the web root');
        self::assertSame(13, $files->disk()->size('tickets/7/a1b2'));
        self::assertNull($files->disk()->size('tickets/7/none'));
        self::assertNull($files->disk()->temporaryUrl('tickets/7/a1b2', 60), 'a local file is streamed, never linked');
    }

    public function test_a_path_cannot_leave_the_disk_or_its_area(): void
    {
        $files = $this->files();
        $files->disk()->put('tickets/1/mine', 'mine');
        file_put_contents($this->base . 'storage/app/secret.txt', 'SECRET');
        file_put_contents($this->base . 'public/index.php', '<?php');

        foreach ([
            '../secret.txt',
            'tickets/../../secret.txt',
            'tickets/1/../../../secret.txt',
            '..\\secret.txt',
            "tickets/1/mine\0.png",
            '/etc/hosts',
            '../../public/index.php',
            'tickets/1',
            'tickets/1/absent',
            '',
        ] as $path) {
            self::assertSame(404, $files->respond($path, 'x')->getStatusCode(), json_encode($path));
        }

        symlink($this->base . 'storage/app/secret.txt', $this->base . 'storage/app/private/tickets/1/link');
        self::assertSame(404, $files->respond('tickets/1/link', 'x')->getStatusCode(), 'a link out of the disk');

        self::assertSame('mine', $this->body($files->respond('tickets/1/mine', 'x')));
    }

    public function test_the_type_is_taken_from_the_content_and_only_real_images_are_shown_in_the_page(): void
    {
        $files = $this->files();
        $disk = $files->disk();
        $disk->put('t/fake.png', '<?php echo "owned"; ?><script>alert(1)</script>');
        $disk->put('t/page.png', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');
        $disk->put('t/vector.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $disk->put(
            't/real.bin',
            (string) base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
                true,
            ),
        );

        foreach (['t/fake.png', 't/page.png', 't/vector.png'] as $path) {
            $response = $files->respond($path, 'photo.png', inline: true);
            self::assertSame('application/octet-stream', $response->headers->get('Content-Type'), $path);
            self::assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'), $path);
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }

        $image = $files->respond('t/real.bin', 'photo.exe', inline: true);
        self::assertSame('image/png', $image->headers->get('Content-Type'));
        self::assertStringStartsWith('inline', (string) $image->headers->get('Content-Disposition'));
        self::assertStringStartsWith(
            'attachment',
            (string) $files->respond('t/real.bin', 'photo.png')->headers->get('Content-Disposition'),
            'shown in the page only when the caller asks',
        );
    }

    public function test_a_large_file_is_streamed_not_loaded(): void
    {
        $files = $this->files();
        $megabytes = 48;
        mkdir($this->base . 'storage/app/private/demos', 0o777, true);
        $handle = fopen($this->base . 'storage/app/private/demos/match.dem', 'wb');
        $chunk = str_repeat('D', 1024 * 1024);
        for ($i = 0; $i < $megabytes; $i++) {
            fwrite($handle, $chunk);
        }
        fclose($handle);
        unset($chunk);

        $response = $files->respond('demos/match.dem', 'match.dem');
        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame((string) ( $megabytes * 1024 * 1024 ), $response->headers->get('Content-Length'));

        $sent = 0;
        $before = memory_get_usage();
        memory_reset_peak_usage();
        ob_start(static function (string $buffer) use (&$sent): string {
            $sent += strlen($buffer);

            return '';
        }, 65536);
        $response->sendContent();
        ob_end_clean();

        self::assertSame($megabytes * 1024 * 1024, $sent);
        self::assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $before, 'the file never sits in memory');
    }

    public function test_uploads_are_limited_and_an_executable_is_refused(): void
    {
        $files = $this->files();
        $refused = [];

        foreach ([
            [$this->upload('shell.php', '<?php'), 1],
            [$this->upload('shell.phtml.jpg', '<?php'), 1],
            [$this->upload('.htaccess', 'AddType'), 1],
            [$this->upload('big.bin', str_repeat('x', ( 1024 * 1024 ) + 1)), 1],
            [$this->upload('empty.bin', ''), 1],
        ] as [$file, $limit]) {
            $caught = null;
            try {
                $files->store($file, 'tickets/9/' . bin2hex(random_bytes(4)), $limit);
            } catch (Exception $e) {
                $caught = $e;
            }
            $refused[$file->getClientOriginalName()] = $caught === null
                ? null
                : [$caught::class, $caught->getMessage()];
            self::assertDirectoryDoesNotExist($this->base . 'storage/app/private/tickets/9');
        }
        self::assertSame(
            [
                'shell.php' => [Exception::class, 'Suspicious file extension detected.'],
                'shell.phtml.jpg' => [Exception::class, 'Suspicious file extension detected.'],
                '.htaccess' => [Exception::class, 'Suspicious file extension detected.'],
                'big.bin' => [Exception::class, 'File size exceeds the maximum limit of 1 MB.'],
                'empty.bin' => [Exception::class, 'File size exceeds the maximum limit of 1 MB.'],
            ],
            $refused,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Path traversal is not allowed.');
        $files->store($this->upload('ok.bin', 'ok'), '../outside', 1);
    }

    public function test_an_area_is_removed_whole_and_nothing_beside_it(): void
    {
        $files = $this->files();
        $disk = $files->disk();
        $disk->put('tickets/1/a', 'a');
        $disk->put('tickets/2/deep/b', 'b');
        $disk->put('demos/keep', 'keep');
        file_put_contents($this->base . 'storage/app/outside.txt', 'outside');
        symlink($this->base . 'storage/app/outside.txt', $this->base . 'storage/app/private/tickets/2/link');

        foreach (['', '/', '..', '../', 'tickets/..', 'tickets/../..'] as $area) {
            self::assertFalse($files->purge($area), json_encode($area));
        }
        self::assertTrue($disk->exists('tickets/1/a'));

        self::assertTrue($files->purge('tickets'));
        self::assertDirectoryDoesNotExist($this->base . 'storage/app/private/tickets');
        self::assertSame('keep', $disk->get('demos/keep'));
        self::assertSame(
            'outside',
            file_get_contents($this->base . 'storage/app/outside.txt'),
            'a link is not followed',
        );
        self::assertTrue($files->purge('never-existed'));
    }

    public function test_the_private_disk_never_resolves_to_the_web_root(): void
    {
        $withoutTheKey = new StorageManager([
            'default' => 'local',
            'disks' => ['local' => ['driver' => 'local', 'root' => 'public']],
        ], $this->base);
        $withoutABucket = new StorageManager([
            'disks' => ['local' => ['root' => 'public'], 'private' => ['driver' => 's3']],
        ], $this->base);

        foreach ([$withoutTheKey, $withoutABucket] as $manager) {
            $manager->disk(PrivateFiles::DISK)->put('m/file', 'x');
            self::assertFileExists($this->base . 'storage/app/private/m/file');
            self::assertSame([], glob($this->base . 'public/*'));
            unlink($this->base . 'storage/app/private/m/file');
        }
    }

    public function test_an_image_is_cleaned_without_being_published(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('GD is needed to re-encode an image.');
        }

        $source = $this->base . 'photo.jpg';
        $image = imagecreatetruecolor(8, 8);
        imagejpeg($image, $source, 90);
        imagedestroy($image);
        $jpeg = (string) file_get_contents($source);
        // A comment segment right after SOI and a script after the end of the image.
        $payload = '<?php system($_GET["c"]); ?>';
        $tainted =
            substr($jpeg, 0, 2) . "\xFF\xFE" . pack('n', strlen($payload) + 2) . $payload . substr($jpeg, 2) . $payload;
        file_put_contents($source, $tainted);

        $clean = $this->uploader()->sanitizeImage(new UploadedFile($source, 'photo.jpg', null, null, true), 1);

        self::assertStringNotContainsString('<?php', $clean);
        self::assertSame("\xFF\xD8", substr($clean, 0, 2));
        self::assertNotFalse(getimagesizefromstring($clean));
        self::assertSame($tainted, file_get_contents($source), 'the upload itself is not rewritten');
        self::assertSame([], glob($this->base . 'public/*'), 'nothing is published');
    }

    public function test_what_is_not_an_image_is_never_returned_as_clean_bytes(): void
    {
        $refused = [];

        foreach ([
            $this->upload('photo.png', '<?php echo 1;'),
            $this->upload('photo.php', "\x89PNG\r\n\x1a\n"),
            $this->upload('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            $this->upload('photo.png', "\x89PNG\r\n\x1a\n" . str_repeat('x', 64)),
        ] as $i => $file) {
            $caught = null;
            try {
                $this->uploader()->sanitizeImage($file, 1);
            } catch (Exception $e) {
                $caught = $e;
            }
            $refused[$i] = $caught === null ? null : [$caught::class, $caught->getMessage()];
        }
        self::assertSame(
            [
                [Exception::class, 'Invalid image file type.'],
                [Exception::class, 'Suspicious file extension detected.'],
                [Exception::class, 'Suspicious file extension detected.'],
                [Exception::class, 'Invalid image file type.'],
            ],
            $refused,
        );
    }

    private function files(): PrivateFiles
    {
        return new PrivateFiles(new StorageManager([
            'default' => 'local',
            'disks' => [
                'local' => ['driver' => 'local', 'root' => 'public', 'url' => ''],
                'private' => ['driver' => 'local', 'root' => 'storage/app/private', 'url' => ''],
            ],
        ], $this->base), $this->uploader());
    }

    private function uploader(): FileUploader
    {
        return new FileUploader(new Filesystem(), new NullLogger());
    }

    private function upload(string $name, string $contents): UploadedFile
    {
        $path = $this->base . bin2hex(random_bytes(6));
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function body(Response $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
