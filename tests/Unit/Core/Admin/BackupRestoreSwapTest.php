<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services;

if (!function_exists(__NAMESPACE__ . '\\__')) {
    function __(string $key, array $replace = []): string
    {
        return $key;
    }
}

namespace Flute\Tests\Unit\Core\Admin;

use Exception;
use Flute\Admin\Packages\Backup\Services\BackupArchiver;
use Flute\Admin\Packages\Backup\Services\BackupFilenameParser;
use Flute\Admin\Packages\Backup\Services\BackupRestorer;
use Flute\Core\Support\FileUploader;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class BackupRestoreSwapTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-restore-swap-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/Modules/Example', 0o755, true);
        file_put_contents($this->base . '/Modules/Example/old.php', 'old');
        file_put_contents($this->base . '/Modules/Example/stale.php', 'stale');

        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->base . '/backup.zip', ZipArchive::CREATE));
        $zip->addFromString('Example/old.php', 'restored');
        $zip->close();
    }

    protected function tearDown(): void
    {
        @chmod($this->base . '/Modules', 0o755);
        ( new Filesystem() )->remove($this->base);
    }

    public function test_the_folder_is_replaced_whole_with_nothing_left_beside_it(): void
    {
        $this->restorer()->swap($this->base . '/backup.zip', $this->base . '/Modules/Example');

        self::assertSame('restored', file_get_contents($this->base . '/Modules/Example/old.php'));
        self::assertFileDoesNotExist($this->base . '/Modules/Example/stale.php');
        self::assertSame(['Example'], array_values(array_diff(scandir($this->base . '/Modules') ?: [], ['.', '..'])));
        $kept = glob($this->base . '/kept/Example-*', GLOB_ONLYDIR) ?: [];
        self::assertCount(1, $kept, 'the replaced folder is kept as a backup');
        self::assertSame('stale', file_get_contents($kept[0] . '/stale.php'));
    }

    public function test_a_folder_copy_replaces_the_module_whole_as_well(): void
    {
        mkdir($this->base . '/modules/Example-2026-12-01-080718', 0o755, true);
        file_put_contents($this->base . '/modules/Example-2026-12-01-080718/old.php', 'restored');

        $restorer = $this->restorer();
        $restorer->destination = $this->base . '/live/Example';
        mkdir($restorer->destination, 0o755, true);
        file_put_contents($restorer->destination . '/stale.php', 'stale');
        $restorer->restoreFromDirectory('modules/Example-2026-12-01-080718');

        self::assertSame(['old.php'], array_values(array_diff(scandir($restorer->destination) ?: [], ['.', '..'])));
        self::assertSame(['Example'], array_values(array_diff(scandir($this->base . '/live') ?: [], ['.', '..'])));
        self::assertCount(2, glob($this->base . '/modules/Example-*', GLOB_ONLYDIR) ?: []);
    }

    public function test_a_failed_swap_keeps_the_live_folder(): void
    {
        chmod($this->base . '/Modules', 0o555);

        $caught = null;
        try {
            $this->restorer()->swap($this->base . '/backup.zip', $this->base . '/Modules/Example');
        } catch (Exception $e) {
            $caught = $e;
        }
        self::assertSame([Exception::class, 'admin-backup.errors.restore_swap_failed'], [
            $caught ? $caught::class : null,
            $caught?->getMessage(),
        ]);
        self::assertSame('old', file_get_contents($this->base . '/Modules/Example/old.php'));
        self::assertFileExists($this->base . '/Modules/Example/stale.php');
    }

    public function test_when_the_restored_folder_cannot_move_in_the_live_one_is_put_back(): void
    {
        $restorer = $this->restorer();
        $restorer->failingMove = 2;

        $caught = null;
        try {
            $restorer->swap($this->base . '/backup.zip', $this->base . '/Modules/Example');
        } catch (Exception $e) {
            $caught = $e;
        }
        self::assertSame([Exception::class, 'admin-backup.errors.restore_swap_failed'], [
            $caught ? $caught::class : null,
            $caught?->getMessage(),
        ]);
        self::assertSame('old', file_get_contents($this->base . '/Modules/Example/old.php'));
        self::assertSame('stale', file_get_contents($this->base . '/Modules/Example/stale.php'));
        self::assertSame(['Example'], array_values(array_diff(scandir($this->base . '/Modules') ?: [], ['.', '..'])));
    }

    private function restorer(): BackupRestoreSwapProbe
    {
        $archiver = new BackupArchiver();

        return new BackupRestoreSwapProbe($this->base, $archiver, new BackupFilenameParser());
    }
}

final class BackupRestoreSwapProbe extends BackupRestorer
{
    public int $failingMove = 0;

    public string $destination = '';

    private int $moves = 0;

    public function swap(string $zipPath, string $destination): void
    {
        $this->replaceDirectoryFromZip($zipPath, $destination, $this->backupPath . '/kept/Example');
    }

    protected function getRestoreDestination(string $type, string $dirName): ?string
    {
        return $this->destination;
    }

    protected function move(string $from, string $to): bool
    {
        return ++$this->moves !== $this->failingMove && parent::move($from, $to);
    }

    protected function uploader(): object
    {
        return new FileUploader(new Filesystem(), new NullLogger());
    }
}
