<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Fonts\FontUploader;
use Flute\Core\Modules\Studio\Fonts\FontUploadException;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class FontUploaderTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-upload-' . bin2hex(random_bytes(6));

        $this->write('core/geist/geist.css', "@font-face{font-family:'Geist'}");
        mkdir($this->root . '/user', 0o775, true);
        mkdir($this->root . '/public', 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->purge($this->root);
    }

    public function test_a_woff2_lands_in_storage_and_in_the_public_tree(): void
    {
        $family = $this->uploader()->upload($this->file('MyFont.woff2', 'wOF2'), 'My Font', '700', 'italic');

        self::assertSame('my-font', $family['slug']);
        self::assertSame('My Font', $family['family']);
        self::assertSame(FontRegistry::SOURCE_USER, $family['source']);
        self::assertSame(
            [['weight' => '700', 'style' => 'italic', 'url' => '/assets/fonts/studio/my-font/700-italic.woff2']],
            $family['faces'],
        );
        self::assertFileExists($this->root . '/user/my-font/700-italic.woff2');
        self::assertFileExists($this->root . '/public/my-font/700-italic.woff2');
        self::assertSame(
            [
                'slug' => 'my-font',
                'family' => 'My Font',
                'faces' => [
                    ['weight' => '700', 'style' => 'italic', 'file' => '700-italic.woff2'],
                ],
            ],
            json_decode((string) file_get_contents($this->root . '/user/my-font/meta.json'), true),
        );
    }

    public function test_woff_is_accepted_next_to_woff2(): void
    {
        $uploader = $this->uploader();
        $uploader->upload($this->file('MyFont.woff2', 'wOF2'), 'My Font');
        $family = $uploader->upload($this->file('MyFont.woff', 'wOFF'), 'My Font', '700');

        self::assertSame(
            ['400-normal.woff2', '700-normal.woff'],
            array_map(static fn(array $face): string => basename((string) $face['url']), $family['faces']),
        );
    }

    public function test_ttf_is_rejected_with_a_conversion_hint(): void
    {
        $error = $this->reject($this->file('MyFont.ttf', "\x00\x01\x00\x00"), 'My Font');

        self::assertSame(FontUploadException::REASON_CONVERT, $error->reason());
        self::assertStringContainsString('WOFF2', $error->getMessage());
        self::assertDirectoryDoesNotExist($this->root . '/user/my-font');
    }

    public function test_otf_is_rejected_as_well(): void
    {
        self::assertSame(
            FontUploadException::REASON_CONVERT,
            $this->reject($this->file('MyFont.otf', 'OTTO'), 'My Font')->reason(),
        );
    }

    public function test_a_foreign_signature_behind_a_font_extension_is_rejected(): void
    {
        $error = $this->reject($this->file('MyFont.woff2', "\x00\x01\x00\x00glyf"), 'My Font');

        self::assertSame(FontUploadException::REASON_SIGNATURE, $error->reason());
        self::assertSame(
            FontUploadException::REASON_SIGNATURE,
            $this->reject($this->file('MyFont.woff', 'wOF2'), 'My Font')->reason(),
        );
        self::assertDirectoryDoesNotExist($this->root . '/user/my-font');
    }

    public function test_a_file_over_two_megabytes_is_rejected(): void
    {
        $file = $this->file('MyFont.woff2', 'wOF2' . str_repeat('a', FontUploader::MAX_BYTES));

        self::assertSame(FontUploadException::REASON_SIZE, $this->reject($file, 'My Font')->reason());
        self::assertDirectoryDoesNotExist($this->root . '/user/my-font');
    }

    public function test_an_empty_file_is_rejected(): void
    {
        self::assertSame(
            FontUploadException::REASON_SIZE,
            $this->reject($this->file('MyFont.woff2', ''), 'My Font')->reason(),
        );
    }

    public function test_the_family_name_is_sanitized_before_it_reaches_disk(): void
    {
        $family = $this->uploader()->upload($this->file('x.woff2', 'wOF2'), "  Pixel<Sans>_1'  ");

        self::assertSame('Pixel Sans 1', $family['family']);
        self::assertSame('pixel-sans-1', $family['slug']);
        self::assertDirectoryExists($this->root . '/user/pixel-sans-1');
    }

    public function test_a_name_without_usable_characters_is_rejected(): void
    {
        self::assertSame(
            FontUploadException::REASON_NAME,
            $this->reject($this->file('x.woff2', 'wOF2'), '***')->reason(),
        );
    }

    public function test_a_name_taken_by_a_core_or_system_family_is_rejected(): void
    {
        self::assertSame(
            FontUploadException::REASON_TAKEN,
            $this->reject($this->file('x.woff2', 'wOF2'), 'geist')->reason(),
        );
        self::assertSame(
            FontUploadException::REASON_TAKEN,
            $this->reject($this->file('x.woff2', 'wOF2'), 'monospace')->reason(),
        );
    }

    public function test_the_ninth_face_of_a_family_is_rejected(): void
    {
        $uploader = $this->uploader();
        $weights = ['100', '200', '300', '400', '500', '600', '700', '800'];

        foreach ($weights as $weight) {
            $uploader->upload($this->file('x.woff2', 'wOF2'), 'My Font', $weight);
        }

        self::assertCount(FontUploader::MAX_FACES, (array) $this->registry()->get('my-font')['faces']);
        self::assertSame(
            FontUploadException::REASON_FACES,
            $this->rejectWith($uploader, $this->file('x.woff2', 'wOF2'), 'My Font', '900')->reason(),
        );
        self::assertFileDoesNotExist($this->root . '/user/my-font/900-normal.woff2');
    }

    public function test_reuploading_the_same_face_replaces_it(): void
    {
        $uploader = $this->uploader();
        $uploader->upload($this->file('x.woff2', 'wOF2'), 'My Font', '400');
        $family = $uploader->upload($this->file('x.woff2', 'wOF2new'), 'My Font', '400');

        self::assertCount(1, $family['faces']);
        self::assertSame('wOF2new', file_get_contents($this->root . '/public/my-font/400-normal.woff2'));
    }

    public function test_remove_drops_both_copies(): void
    {
        $uploader = $this->uploader();
        $uploader->upload($this->file('x.woff2', 'wOF2'), 'My Font');

        self::assertTrue($uploader->remove('My Font'));
        self::assertDirectoryDoesNotExist($this->root . '/user/my-font');
        self::assertDirectoryDoesNotExist($this->root . '/public/my-font');
        self::assertFalse($uploader->remove('geist'));
    }

    private function reject(UploadedFile $file, string $family): FontUploadException
    {
        return $this->rejectWith($this->uploader(), $file, $family);
    }

    private function rejectWith(
        FontUploader $uploader,
        UploadedFile $file,
        string $family,
        string $weight = '400',
    ): FontUploadException {
        try {
            $uploader->upload($file, $family, $weight);
        } catch (FontUploadException $error) {
            return $error;
        }

        self::fail('The upload was accepted.');
    }

    private function uploader(): FontUploader
    {
        return new FontUploader($this->registry());
    }

    private function registry(): FontRegistry
    {
        return new FontRegistry($this->root . '/core', $this->root . '/user', $this->root . '/public', []);
    }

    private function file(string $name, string $contents): UploadedFile
    {
        $path = $this->root . '/incoming-' . bin2hex(random_bytes(4));
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->root . '/' . $relative;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }

        file_put_contents($path, $contents);
    }

    private function purge(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->purge($entry) : unlink($entry);
        }

        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
