<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\FileUploader;
use Flute\Core\Support\Media\ImageFile;
use Flute\Core\Support\Media\MediaException;
use Flute\Core\Support\Media\MediaFolders;
use Flute\Core\Support\Media\MediaMeta;
use Flute\Core\Support\Media\MediaUsage;
use Flute\Core\Support\MediaLibrary;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaLibraryTest extends FluteTestCase
{
    private string $base;

    private string $uploads;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir() . '/flute-media-' . bin2hex(random_bytes(5)) . '/';
        $this->uploads = $this->base . 'public/assets/uploads';
        $this->config = $this->base . 'config';
        mkdir($this->uploads, 0o777, true);
        mkdir($this->config, 0o777, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);

        parent::tearDown();
    }

    public function test_upload_rejects_a_file_that_is_not_an_image(): void
    {
        $this->expectFailure('media.errors.invalid', fn() => $this->library()->upload($this->file(
            'fake.png',
            'hello',
        )));
        self::assertSame([], glob($this->uploads . '/*'));
    }

    public function test_upload_refuses_a_type_the_field_does_not_take(): void
    {
        $svg = $this->file(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>',
        );

        $this->expectFailure('media.errors.type', fn() => $this->library()->upload($svg, ['png', 'jpg']));
    }

    public function test_svg_upload_is_sanitized_and_stored_under_a_random_name(): void
    {
        $item = $this->library()->upload($this->file(
            'x.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 60" onload="alert(1)">'
            . '<script>alert(2)</script><rect width="120" height="60"/></svg>',
        ));

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.svg$/', $item['name']);
        self::assertSame([120, 60], [$item['width'], $item['height']]);
        $stored = (string) file_get_contents($this->uploads . '/' . $item['name']);
        self::assertStringNotContainsStringIgnoringCase('script', $stored);
        self::assertStringNotContainsStringIgnoringCase('onload', $stored);
    }

    public function test_raster_upload_keeps_the_image_and_reports_dimensions(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not available.');
        }

        // GIF: PNG/JPEG may be converted to WebP by config, which unit tests do not boot.
        $item = $this->library()->upload($this->file('photo.gif', $this->gif(40, 20)));

        self::assertSame('gif', $item['ext']);
        self::assertSame([40, 20], [$item['width'], $item['height']]);
        self::assertFileExists($this->uploads . '/' . $item['name']);
    }

    public function test_the_same_bytes_uploaded_again_answer_the_file_already_there(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>';
        $first = $this->library()->upload($this->file('a.svg', $svg));
        $again = $this->library()->upload($this->file('b.svg', $svg));

        self::assertSame($first['name'], $again['name']);
        self::assertTrue($again['duplicate']);
        self::assertCount(1, glob($this->uploads . '/*'));

        $this->library()->delete($first['name']);
        self::assertArrayNotHasKey('duplicate', $this->library()->upload($this->file('c.svg', $svg)));
    }

    public function test_a_duplicate_of_a_type_the_field_refuses_gets_the_type_refusal(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>';
        $this->library()->upload($this->file('a.svg', $svg));

        try {
            $this->library()->upload($this->file('b.svg', $svg), ['png', 'jpg']);
            self::fail('a raster-only field took an SVG');
        } catch (MediaException $e) {
            self::assertSame('media.errors.type', $e->getMessage());
        }
    }

    public function test_alt_text_and_title_are_saved_cleaned_and_searchable(): void
    {
        $this->put('a1b2.png');
        $this->put('c3d4.png');
        $library = $this->library();

        $item = $library->saveMeta('a1b2.png', "  Orange\ncircle\x07  ", 'Logo');

        self::assertSame('Orange circle', $item['alt']);
        self::assertSame('Logo', $item['title']);
        self::assertSame('Orange circle', $this->library()->item('a1b2.png')['alt']);
        self::assertSame(['a1b2.png'], array_column($library->list(['q' => 'circle'])['items'], 'name'));
    }

    public function test_focal_point_lives_beside_alt_text_and_the_centre_clears_it(): void
    {
        $this->put('hero.png');
        $meta = new MediaMeta($this->base . 'storage/media.json');
        $library = $this->library();

        self::assertNull($library->item('hero.png')['focus']);
        self::assertSame([30.0, 100.0], $library->saveFocus('hero.png', ['30', '140'])['focus']);
        self::assertSame('Hero', $library->saveMeta('hero.png', '', 'Hero')['title']);
        self::assertSame([30.0, 100.0], $library->item('hero.png')['focus']);
        self::assertSame('30% 100%', $meta->position('hero.png'));

        $library->saveMeta('hero.png', '', '');
        $library->saveFocus('hero.png', ['50', '50']);

        self::assertSame('', $meta->position('hero.png'));
        self::assertSame([], $meta->all());
    }

    public function test_crop_saves_a_new_file_and_leaves_the_original_alone(): void
    {
        if (!ImageFile::canCrop() || !function_exists('imagewebp')) {
            self::markTestSkipped('GD is not available.');
        }

        $image = imagecreatetruecolor(40, 20);
        imagewebp($image, $this->uploads . '/wide.webp'); // WebP: PNG/JPEG uploads may be converted by config
        $library = $this->library();
        $library->saveMeta('wide.webp', 'A wide picture', '');

        $item = $library->crop('wide.webp', 30, 0, 200, 20);

        self::assertNotSame('wide.webp', $item['name']);
        self::assertSame([10, 20], [$item['width'], $item['height']]);
        self::assertSame('A wide picture', $item['alt']);
        self::assertSame([40, 20], array_slice((array) getimagesize($this->uploads . '/wide.webp'), 0, 2));
    }

    public function test_crop_refuses_formats_it_would_flatten(): void
    {
        $this->put('logo.svg');
        file_put_contents($this->uploads . '/spin.gif', $this->gif(4, 4));

        $this->expectFailure('media.errors.crop_type', fn() => $this->library()->crop('logo.svg', 0, 0, 1, 1));
        $this->expectFailure('media.errors.crop_type', fn() => $this->library()->crop('spin.gif', 0, 0, 1, 1));
    }

    public function test_requests_can_only_name_files_inside_the_library(): void
    {
        $this->put('ok.png');
        file_put_contents($this->base . 'secret.png', 'x');

        foreach (['../secret.png', '../../secret.png', 'sub/ok.png', 'ok.php', '', 'missing.png'] as $name) {
            $this->expectFailure('media.errors.not_found', fn() => $this->library()->saveMeta($name, 'x', ''));
            $this->expectFailure('media.errors.not_found', fn() => $this->library()->delete($name));
        }

        self::assertFileExists($this->base . 'secret.png');
    }

    public function test_delete_is_refused_while_the_file_is_used_and_allowed_after(): void
    {
        $this->put('used.png');
        $this->put('free.png');
        file_put_contents($this->config . '/app.php', "<?php return ['logo' => 'assets/uploads/used.png'];");
        $library = $this->library();

        try {
            $library->delete('used.png');
            self::fail('A file in use was deleted.');
        } catch (MediaException $e) {
            self::assertSame('media.errors.in_use', $e->getMessage());
            self::assertSame(['config/app.php'], $e->usage);
            self::assertSame(409, $e->status);
        }

        self::assertFileExists($this->uploads . '/used.png');

        $library->delete('free.png');
        self::assertFileDoesNotExist($this->uploads . '/free.png');

        file_put_contents($this->config . '/app.php', "<?php return ['logo' => ''];");
        $library->delete('used.png');
        self::assertFileDoesNotExist($this->uploads . '/used.png');
    }

    public function test_usage_filter_and_json_escaped_references(): void
    {
        $this->put('used.webp');
        $this->put('free.webp');
        // Stored as JSON: slashes escaped.
        file_put_contents(
            $this->config . '/theme.php',
            '<?php return [\'bg\' => \'{"u":"\/assets\/uploads\/used.webp"}\'];',
        );
        $library = $this->library();

        self::assertSame(['used.webp'], array_column($library->list(['usage' => 'used'])['items'], 'name'));
        self::assertSame(['free.webp'], array_column($library->list(['usage' => 'unused'])['items'], 'name'));
        self::assertSame(['config/theme.php'], $library->item('used.webp')['usage']);
    }

    public function test_list_filters_by_type_and_accepted_extensions(): void
    {
        foreach (['a.png', 'b.jpg', 'c.svg', 'd.gif', 'notes.txt'] as $name) {
            $this->put($name);
        }

        $library = $this->library();

        self::assertSame(['c.svg'], array_column($library->list(['type' => 'svg'])['items'], 'name'));
        self::assertEqualsCanonicalizing(
            ['a.png', 'b.jpg', 'd.gif'],
            array_column($library->list(['ext' => ['png', 'jpg', 'gif']])['items'], 'name'),
        );
        self::assertSame(4, $library->list([])['total']);
    }

    public function test_replace_keeps_the_name_and_refuses_another_format(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not available.');
        }

        $library = $this->library();
        $item = $library->upload($this->file('a.gif', $this->gif(10, 10)));

        $fresh = $library->replace($item['name'], $this->file('b.gif', $this->gif(30, 12)));
        self::assertSame($item['name'], $fresh['name']);
        self::assertSame([30, 12], [$fresh['width'], $fresh['height']]);
        self::assertCount(1, glob($this->uploads . '/*') ?: []);

        $svg = $this->file('c.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"/>');
        $this->expectFailure('media.errors.type', static fn() => $library->replace($item['name'], $svg));
        self::assertCount(1, glob($this->uploads . '/*') ?: []);
    }

    public function test_upload_by_url_refuses_private_hosts_and_other_schemes(): void
    {
        foreach ([
            'http://127.0.0.1/a.png',
            'http://10.0.0.8/a.png',
            'http://[::1]/a.png',
            'http://localhost/a.png',
        ] as $url) {
            $this->expectFailure('media.errors.url_blocked', fn() => $this->library()->uploadFromUrl($url));
        }

        foreach ([
            'ftp://example.com/a.png',
            'file:///etc/passwd',
            'https://user:pw@example.com/a.png',
            'nope',
        ] as $url) {
            $this->expectFailure('media.errors.url_invalid', fn() => $this->library()->uploadFromUrl($url));
        }
    }

    public function test_library_is_open_to_admins_and_studio_editors_only(): void
    {
        $as = static fn(array $held): \Closure => static fn(string $p): bool => in_array($p, $held, true);

        self::assertTrue(MediaLibrary::allowed($as(['admin'])));
        self::assertTrue(MediaLibrary::allowed($as(['sections.edit'])));
        self::assertTrue(MediaLibrary::allowed($as(['sections.theme'])));
        self::assertFalse(MediaLibrary::allowed($as([])));
        self::assertFalse(MediaLibrary::allowed($as(['sections.publish', 'admin.users.view'])));
    }

    public function test_folders_group_files_and_keep_them_when_renamed_or_deleted(): void
    {
        $this->put('a1.png');
        $this->put('b2.png');
        $library = $this->library();
        $library->folders->create('', 'Servers');
        $library->folders->create('Servers', 'CS2');
        $library->move(['a1.png'], 'Servers/CS2');
        $names = static fn(array $filter): array => array_column($library->list($filter)['items'], 'name');

        self::assertSame(['b2.png'], $names(['folder' => '']));
        self::assertSame([], $names(['folder' => 'Servers']));
        self::assertSame(['a1.png'], $names(['folder' => 'Servers', 'q' => 'a1']));
        self::assertSame(['a1.png', 'b2.png'], $names(['sort' => 'name']));

        $library->folders->rename('Servers', 'Games');
        self::assertSame(['a1.png'], $names(['folder' => 'Games/CS2']));
        self::assertSame(1, $library->folderTree()['folders'][0]['count']);

        $library->folders->delete('Games/CS2');
        self::assertSame(['a1.png'], $names(['folder' => 'Games']));
        $library->folders->delete('Games');
        self::assertSame([], $library->folders->all());
        self::assertSame(2, $library->list(['folder' => ''])['total']);
    }

    public function test_a_folder_name_must_be_free_and_plain_and_its_parent_known(): void
    {
        $folders = $this->library()->folders;
        $folders->create('', 'Карты');

        $this->expectFailure('media.errors.folder_exists', static fn() => $folders->create('', 'карты'));
        $this->expectFailure('media.errors.folder_name', static fn() => $folders->create('', 'a/b'));
        $this->expectFailure('media.errors.folder_name', static fn() => $folders->create('', '  '));
        $this->expectFailure('media.errors.folder_missing', static fn() => $folders->create('Нет', 'x'));
        $this->expectFailure('media.errors.folder_missing', static fn() => $folders->delete(''));
    }

    private function library(): MediaLibrary
    {
        return new MediaLibrary(
            new class(new Filesystem(), new NullLogger(), $this->base) extends FileUploader {
                public function __construct(
                    Filesystem $filesystem,
                    NullLogger $logger,
                    private readonly string $root,
                ) {
                    parent::__construct($filesystem, $logger);
                }

                protected function basePath(): string
                {
                    return rtrim($this->root, '/') . '/';
                }
            },
            $this->uploads,
            new MediaMeta($this->base . 'storage/media.json'),
            new MediaUsage($this->config),
            static fn(string $path): string => '/' . $path,
            new MediaFolders($this->base . 'storage/folders.json'),
        );
    }

    private function put(string $name): void
    {
        file_put_contents($this->uploads . '/' . $name, 'x');
    }

    private function file(string $name, string $contents): UploadedFile
    {
        $path = $this->base . bin2hex(random_bytes(4)) . '-' . $name;
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function gif(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagegif($image);

        return (string) ob_get_clean();
    }

    private function expectFailure(string $key, callable $call): void
    {
        try {
            $call();
            self::fail('Expected ' . $key);
        } catch (MediaException $e) {
            self::assertSame($key, $e->getMessage());
        }
    }
}
