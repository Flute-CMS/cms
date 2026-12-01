<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Admin\Packages\MainSettings\Handlers\CheckStorageAction;
use Flute\Core\Storage\LocalStorageDisk;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\S3StorageDisk;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\FileUploader;
use Flute\Core\Support\Media\MediaFolders;
use Flute\Core\Support\Media\MediaMeta;
use Flute\Core\Support\Media\MediaUsage;
use Flute\Core\Support\MediaLibrary;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Storage\MemoryDisk;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

require_once __DIR__ . '/../../../Support/translator_stub.php';

final class PublicFilesTest extends FluteTestCase
{
    private string $base;

    private MemoryDisk $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir() . '/flute-public-' . bin2hex(random_bytes(5)) . '/';
        mkdir($this->base . 'public/assets/uploads', 0o777, true);
        $this->disk = new MemoryDisk();
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);

        parent::tearDown();
    }

    public function test_a_local_default_disk_changes_nothing(): void
    {
        $files = new PublicFiles(new StorageManager(['default' => 'local'], $this->base), $this->base . 'public/');
        $file = $this->local('a.svg');

        self::assertNull($files->remote());
        self::assertNull($files->url('assets/uploads/a.svg'));
        self::assertFalse($files->publish('assets/uploads/a.svg', $file));
        self::assertFileExists($file);
    }

    public function test_a_published_upload_leaves_the_server_and_is_addressed_on_the_disk(): void
    {
        $files = $this->files();
        $name = $this->fileName('png');

        self::assertTrue($files->publish('assets/uploads/' . $name, $this->local($name, $this->png(40, 30))));
        self::assertFileDoesNotExist($this->base . 'public/assets/uploads/' . $name);
        self::assertTrue($this->disk->exists('assets/uploads/' . $name));
        self::assertSame(
            'https://bucket.test/assets/uploads/' . $name . '?v=1',
            $files->url('/assets/uploads/' . $name . '?v=1'),
        );
        self::assertSame(40, $files->facts('assets/uploads/' . $name)['width'] ?? null);
    }

    public function test_a_file_uploaded_before_the_switch_is_still_served_by_the_site(): void
    {
        $this->local('old.webp');

        self::assertNull($this->files()->url('assets/uploads/old.webp'));
        self::assertSame('https://bucket.test/assets/uploads/new.webp', $this->files()->url('assets/uploads/new.webp'));
    }

    public function test_only_public_upload_paths_are_handled(): void
    {
        $files = $this->files();

        self::assertNull($files->url('assets/css/app.css'));
        self::assertNull($files->url('assets/uploads/../../config/app.php'));
        self::assertFalse($files->publish('config/app.php', $this->local('x.svg')));
    }

    public function test_the_uploader_writes_new_files_to_the_disk_and_removes_and_replaces_them_there(): void
    {
        $uploader = $this->uploader();
        $first = $uploader->putUpload(bin2hex(random_bytes(16)) . '.svg', '<svg>1</svg>');
        $second = $uploader->putUpload(bin2hex(random_bytes(16)) . '.svg', '<svg>2</svg>');

        self::assertSame('<svg>1</svg>', $this->disk->get($first));
        self::assertFileDoesNotExist($this->base . 'public/' . $first);

        $uploader->replaceUpload(basename($second), basename($first));
        self::assertSame('<svg>2</svg>', $this->disk->get($first));
        self::assertFalse($this->disk->exists($second));

        $uploader->removeUploadedFile($first);
        self::assertFalse($this->disk->exists($first));
    }

    public function test_replacing_a_file_kept_on_the_server_moves_it_to_the_disk(): void
    {
        $uploader = $this->uploader();
        $old = $this->fileName('svg');
        $this->local($old, '<svg>old</svg>');
        $fresh = $uploader->putUpload(bin2hex(random_bytes(16)) . '.svg', '<svg>new</svg>');

        $uploader->replaceUpload(basename($fresh), $old);

        self::assertFileDoesNotExist($this->base . 'public/assets/uploads/' . $old);
        self::assertSame('<svg>new</svg>', $this->disk->get('assets/uploads/' . $old));
    }

    public function test_the_media_library_lists_files_on_both_and_describes_remote_ones(): void
    {
        $uploader = $this->uploader();
        $this->local('old.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 20"></svg>');
        $remote = basename($uploader->putUpload(
            bin2hex(random_bytes(16)) . '.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 30 40"></svg>',
        ));
        $library = new MediaLibrary(
            $uploader,
            null,
            new MediaMeta($this->base . 'meta.json'),
            new MediaUsage($this->base . 'config'),
            static fn(string $path): string => '/' . $path,
            new MediaFolders($this->base . 'folders.json'),
        );

        $names = array_column($library->list([])['items'], 'name');
        sort($names);
        $expected = ['old.svg', $remote];
        sort($expected);
        self::assertSame($expected, $names);

        $item = $library->item($remote);
        self::assertSame([30, 40], [$item['width'], $item['height']]);

        $library->delete($remote);
        self::assertFalse($this->disk->exists('assets/uploads/' . $remote));
    }

    public function test_private_and_backup_disks_without_a_bucket_fall_back_to_their_own_folders(): void
    {
        $manager = new StorageManager([
            'default' => 'local',
            'disks' => [
                'local' => ['driver' => 'local', 'root' => 'public'],
                'backups' => ['driver' => 's3', 'root' => 'storage/app/backups'],
                'private' => ['driver' => 's3', 'root' => 'storage/app/private'],
            ],
        ], $this->base);

        $backups = $manager->disk('backups');
        $private = $manager->disk('private');
        self::assertInstanceOf(LocalStorageDisk::class, $backups);
        self::assertInstanceOf(LocalStorageDisk::class, $private);
        self::assertSame($this->base . 'storage/app/backups', $backups->root());
        self::assertSame($this->base . 'storage/app/private', $private->root());
    }

    public function test_an_s3_default_without_a_bucket_stays_local(): void
    {
        $manager = new StorageManager(['default' => 's3', 'disks' => ['s3' => ['driver' => 's3']]], $this->base);

        self::assertSame('local', $manager->getDefaultDiskName());
    }

    public function test_the_storage_check_names_the_problem_without_the_message(): void
    {
        $config = ['bucket' => 'b', 'key' => 'AKIA'];

        self::assertStringEndsWith(
            '.incomplete',
            CheckStorageAction::run(['bucket' => 'b'], false, $this->s3(null))['text'],
        );
        self::assertTrue(CheckStorageAction::run($config, false, $this->s3(null))['ok']);

        $refused = CheckStorageAction::run($config, false, $this->s3('InvalidAccessKeyId'));
        self::assertFalse($refused['ok']);
        self::assertStringContainsString('storage_check.bad_key', $refused['text']);
        self::assertStringNotContainsString('AKIA', $refused['text']);

        self::assertStringContainsString(
            '.unreachable',
            CheckStorageAction::run($config, false, $this->s3(''))['text'],
        );
        self::assertStringContainsString(
            '.failed SlowDown',
            CheckStorageAction::run($config, false, $this->s3('SlowDown'))['text'],
        );
    }

    private function files(): PublicFiles
    {
        return new PublicFiles($this->manager(), $this->base . 'public/');
    }

    private function manager(): StorageManager
    {
        return new StorageManager(['default' => 'memory'], $this->base, null, ['memory' => $this->disk]);
    }

    private function uploader(): FileUploader
    {
        return new class(new Filesystem(), new NullLogger(), $this->manager(), $this->base) extends FileUploader {
            public function __construct(
                Filesystem $filesystem,
                NullLogger $logger,
                StorageManager $storage,
                private readonly string $root,
            ) {
                parent::__construct($filesystem, $logger, $storage);
            }

            protected function basePath(): string
            {
                return $this->root;
            }
        };
    }

    private function s3(?string $error): S3StorageDisk
    {
        $fs = new class($error) {
            private array $objects = [];

            public function __construct(
                private readonly ?string $error,
            ) {
            }

            public function write(string $path, string $contents): void
            {
                if ($this->error !== null) {
                    $aws = new class('The AWS Access Key Id AKIA does not exist') extends RuntimeException {
                        public string $awsCode = '';

                        public function getAwsErrorCode(): ?string
                        {
                            return $this->awsCode === '' ? null : $this->awsCode;
                        }
                    };
                    $aws->awsCode = $this->error;

                    throw new RuntimeException('Unable to write', 0, $aws);
                }
                $this->objects[$path] = $contents;
            }

            public function read(string $path): string
            {
                return $this->objects[$path];
            }

            public function delete(string $path): void
            {
                unset($this->objects[$path]);
            }
        };

        return new S3StorageDisk(['bucket' => 'b'], null, $fs);
    }

    private function local(string $name, string $contents = '<svg></svg>'): string
    {
        file_put_contents($this->base . 'public/assets/uploads/' . $name, $contents);

        return $this->base . 'public/assets/uploads/' . $name;
    }

    private function fileName(string $ext): string
    {
        return bin2hex(random_bytes(16)) . '.' . $ext;
    }

    private function png(int $width, int $height): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is needed to draw the test picture');
        }
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }
}
