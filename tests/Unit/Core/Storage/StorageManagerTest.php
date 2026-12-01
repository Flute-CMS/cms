<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Core\Storage\LocalStorageDisk;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Storage\S3StorageDisk;
use Flute\Core\Storage\StorageManager;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\AbstractLogger;

/**
 * StorageManager disk resolution + the inert-safe S3 fallback contract.
 */
final class StorageManagerTest extends FluteTestCase
{
    private function config(string $default): array
    {
        return [
            'default' => $default,
            'disks' => [
                'local' => ['driver' => 'local', 'root' => sys_get_temp_dir(), 'url' => 'https://cdn.test'],
                's3' => [
                    'driver' => 's3',
                    'bucket' => 'b',
                    'endpoint' => 'https://s3.test',
                    'key' => 'k',
                    'secret' => 's',
                ],
            ],
        ];
    }

    public function test_default_disk_is_local(): void
    {
        $manager = new StorageManager($this->config('local'), sys_get_temp_dir() . '/');

        self::assertSame('local', $manager->getDefaultDiskName());
        self::assertInstanceOf(LocalStorageDisk::class, $manager->default());
    }

    public function test_disk_resolution_is_memoised(): void
    {
        $manager = new StorageManager($this->config('local'), sys_get_temp_dir() . '/');

        self::assertSame($manager->disk('local'), $manager->disk('local'));
    }

    public function test_s3_default_without_a_bucket_falls_back_to_local_and_warns(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        $config = $this->config('s3');
        $config['disks']['s3']['bucket'] = '';
        $manager = new StorageManager($config, sys_get_temp_dir() . '/', $logger);

        self::assertSame('local', $manager->getDefaultDiskName());
        self::assertInstanceOf(LocalStorageDisk::class, $manager->default());
        self::assertNotEmpty($logger->messages);
        self::assertStringContainsString('s3', strtolower(implode(' ', $logger->messages)));
    }

    public function test_a_named_s3_disk_is_remote_only_with_a_bucket(): void
    {
        $with = new StorageManager($this->config('local'), sys_get_temp_dir() . '/');
        $config = $this->config('local');
        unset($config['disks']['s3']['bucket']);
        $without = new StorageManager($config, sys_get_temp_dir() . '/');

        self::assertInstanceOf(S3StorageDisk::class, $with->disk('s3'));
        self::assertTrue($with->hasRemote());
        self::assertInstanceOf(LocalStorageDisk::class, $without->disk('s3'));
        self::assertFalse($without->hasRemote());
    }

    public function test_the_remote_private_disk_shares_the_bucket_and_without_it_stays_in_the_private_folder(): void
    {
        $base = sys_get_temp_dir() . '/flute-remote-' . bin2hex(random_bytes(4)) . '/';
        $config = $this->config('local');
        $remote = ( new StorageManager($config, $base) )->disk(PrivateFiles::REMOTE_DISK);
        unset($config['disks']['s3']);
        $local = ( new StorageManager($config, $base) )->disk(PrivateFiles::REMOTE_DISK);

        self::assertInstanceOf(S3StorageDisk::class, $remote);
        self::assertSame('https://s3.test/b/private_remote/a.dem', $remote->url('a.dem'));
        self::assertInstanceOf(LocalStorageDisk::class, $local);
        self::assertSame($base . 'storage/app/private', $local->root());
    }
}
