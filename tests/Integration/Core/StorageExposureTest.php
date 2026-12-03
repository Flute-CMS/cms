<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\MainSettings\Services\Settings\StorageSection;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Storage\StorageManager;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Storage\MemoryDisk;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StorageExposureTest extends IntegrationTestCase
{
    public function test_settings_that_open_private_files_to_everyone_are_not_saved(): void
    {
        $this->bootApp();
        $registry = new SettingsRegistry();
        ( new StorageSection() )->register($registry);
        $definitions = $registry->definitionsFor('storage');
        self::assertNotSame([], $definitions);
        $posted = [
            'public_disk' => 's3',
            'private_disk' => 's3',
            'backup_disk' => 'local',
            's3_bucket' => 'site',
            's3_key' => 'k',
            's3_secret' => 's',
        ];
        $disk = new MemoryDisk();
        $storage = new StorageManager([], BASE_PATH, null, ['private' => $disk]);

        $refused = StorageSection::refusal($definitions, $posted, $storage, static fn(): bool => true);
        self::assertStringContainsString('(private/, private_remote/)', (string) $refused);
        self::assertSame([], $disk->files);
        self::assertNull(StorageSection::refusal($definitions, $posted, $storage, static fn(): bool => false));
        config()->set('filesystems.disks.private_remote.bucket', 'own-copies');
        self::assertNull(StorageSection::refusal(
            $definitions,
            ['private_disk' => 'local'] + $posted,
            $storage,
            static fn(): bool => true,
        ));
    }
}
