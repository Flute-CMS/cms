<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Admin\Packages\MainSettings\Handlers\CheckStorageAction;
use Flute\Core\Storage\PrivateExposure;
use Flute\Core\Storage\StorageManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Storage\MemoryDisk;

require_once __DIR__ . '/../../../Support/translator_stub.php';

final class PrivateExposureTest extends FluteTestCase
{
    private const CONFIG = [
        'default' => 's3',
        'disks' => [
            's3' => ['driver' => 's3', 'bucket' => 'site'],
            'private' => ['driver' => 's3', 'bucket' => ''],
            'backups' => ['driver' => 's3', 'bucket' => 'site-backups'],
        ],
    ];

    public function test_only_disks_without_a_bucket_of_their_own_share_the_public_one(): void
    {
        self::assertSame(['private', 'private_remote'], PrivateExposure::shared(self::CONFIG));

        $same = self::CONFIG;
        $same['disks']['backups']['bucket'] = 'site';
        self::assertSame(['private', 'backups', 'private_remote'], PrivateExposure::shared($same));

        $local = self::CONFIG;
        $local['disks']['private']['driver'] = 'local';
        self::assertSame(['private_remote'], PrivateExposure::shared($local));
        self::assertSame([], PrivateExposure::shared(['disks' => ['private' => ['driver' => 's3']]]));
    }

    public function test_a_shared_disk_is_exposed_when_its_probe_answers_at_the_public_address(): void
    {
        $disk = new MemoryDisk('https://site.test/private');
        $storage = new StorageManager(self::CONFIG, '/tmp/', null, [
            'private' => $disk,
            'private_remote' => new MemoryDisk('https://site.test/private_remote'),
        ]);
        $asked = [];

        $open = PrivateExposure::exposed(self::CONFIG, $storage, static function (string $url) use (&$asked): bool {
            $asked[] = $url;

            return true;
        });
        self::assertSame(['private', 'private_remote'], $open);
        self::assertStringStartsWith('https://site.test/private/flute-check-', $asked[0]);
        self::assertSame([], $disk->files, 'the probe is removed');

        self::assertSame([], PrivateExposure::exposed(self::CONFIG, $storage, static fn(): bool => false));
    }

    public function test_the_storage_check_fails_with_the_policy_when_private_files_are_public(): void
    {
        $storage = new StorageManager(self::CONFIG, '/tmp/', null, [
            'private' => new MemoryDisk(),
            'private_remote' => new MemoryDisk(),
        ]);
        $ok = ['ok' => true, 'text' => 'ok'];

        $result = CheckStorageAction::guarded($ok, self::CONFIG, $storage, static fn(): bool => true);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('storage_check.private_public', $result['text']);
        self::assertStringContainsString('arn:aws:s3:::site/assets/*', (string) ( $result['snippet'] ?? '' ));

        self::assertSame($ok, CheckStorageAction::guarded($ok, self::CONFIG, $storage, static fn(): bool => false));
        $failed = ['ok' => false, 'text' => 'bad key'];
        self::assertSame($failed, CheckStorageAction::guarded(
            $failed,
            self::CONFIG,
            $storage,
            static fn(): bool => true,
        ));
    }
}
