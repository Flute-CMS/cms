<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Core\Support\LifecycleLock;
use Flute\Core\Update\MaintenanceWindow;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

final class BackupRestoreMaintenanceTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-restore-maint-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/storage/app', 0o755, true);
        mkdir($this->base . '/public', 0o755, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_a_restore_runs_with_the_site_closed_and_reopens_it(): void
    {
        $service = $this->service(null);

        $service->restoreBackup('cms-2026-10-17.zip', false);

        self::assertSame([['restore cms-2026-10-17.zip', true, true]], $service->seen);
        self::assertFileDoesNotExist($this->base . '/storage/app/.maintenance-composer');
        self::assertFileDoesNotExist($this->base . '/public/.maintenance-composer');
    }

    public function test_a_failed_restore_reopens_the_site_and_frees_the_lock(): void
    {
        $service = $this->service('disk full');

        try {
            $service->restoreBackup('cms-2026-10-17.zip', false);
            self::fail('The restore failure must propagate.');
        } catch (RuntimeException $e) {
            self::assertSame('disk full', $e->getMessage());
        }

        self::assertFileDoesNotExist($this->base . '/public/.maintenance-composer');
        self::assertTrue(( new LifecycleLock($this->base . '/lifecycle.lock') )->acquire('next'));
    }

    private function service(?string $failure): RestoreProbeBackupService
    {
        $service = ( new \ReflectionClass(RestoreProbeBackupService::class) )->newInstanceWithoutConstructor();
        $service->base = $this->base;
        $service->failure = $failure;

        return $service;
    }
}

class RestoreProbeBackupService extends BackupService
{
    public string $base;

    public ?string $failure;

    /** @var list<array{string, bool, bool}> */
    public array $seen = [];

    private ?LifecycleLock $lock = null;

    protected function lifecycleLock(): LifecycleLock
    {
        return $this->lock ??= new LifecycleLock($this->base . '/lifecycle.lock');
    }

    protected function maintenance(): MaintenanceWindow
    {
        return new MaintenanceWindow($this->base);
    }

    protected function restoreFromZip(string $filename): void
    {
        $this->seen[] = [
            'restore ' . $filename,
            is_file($this->base . '/storage/app/.maintenance-composer'),
            !( new LifecycleLock($this->base . '/lifecycle.lock') )->acquire('other'),
        ];

        if ($this->failure !== null) {
            throw new RuntimeException($this->failure);
        }
    }
}
