<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ArchiveReplaceDirectoryTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir() . '/flute-replace-dir-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/new', 0o755, true);
        mkdir($this->base . '/live/Example', 0o755, true);
        file_put_contents($this->base . '/new/kept.php', 'new');
        file_put_contents($this->base . '/live/Example/kept.php', 'old');
        file_put_contents($this->base . '/live/Example/dropped.php', 'old');
        mkdir($this->base . '/live/Example/.git', 0o755, true);
        file_put_contents($this->base . '/live/Example/.git/HEAD', 'ref: refs/heads/main');
        file_put_contents($this->base . '/live/Example/data.json', '{"written":"by the module"}');
    }

    protected function tearDown(): void
    {
        ( new ModuleArchiveInstaller() )->recursiveDelete($this->base);
        parent::tearDown();
    }

    public function test_an_update_leaves_no_file_the_new_version_dropped(): void
    {
        $target = $this->base . '/live/Example';

        ( new ModuleArchiveInstaller() )->replaceDirectory(
            $this->base . '/new',
            $target,
            static fn() => null,
            $this->base . '/backup/Example',
        );

        self::assertSame('new', file_get_contents($target . '/kept.php'));
        self::assertFileDoesNotExist($target . '/dropped.php');
        self::assertSame(['.', '..', 'Example'], scandir($this->base . '/live'));
    }

    public function test_the_replaced_folder_stays_recoverable_and_only_the_newest_backups_are_kept(): void
    {
        foreach (['2020-01-01-000000', '2020-01-02-000000', '2020-01-03-000000'] as $date) {
            mkdir($this->base . '/backup/Example-' . $date, 0o755, true);
        }
        mkdir($this->base . '/backup/Example-2-2020-01-01-000000', 0o755, true);

        ( new ModuleArchiveInstaller() )->replaceDirectory(
            $this->base . '/new',
            $this->base . '/live/Example',
            static fn() => null,
            $this->base . '/backup/Example',
        );

        $backups = glob($this->base . '/backup/Example-[0-9][0-9][0-9][0-9]-*', GLOB_ONLYDIR) ?: [];
        rsort($backups);
        self::assertCount(3, $backups);
        self::assertNotContains($this->base . '/backup/Example-2020-01-01-000000', $backups);
        self::assertSame('ref: refs/heads/main', file_get_contents($backups[0] . '/.git/HEAD'));
        self::assertSame('{"written":"by the module"}', file_get_contents($backups[0] . '/data.json'));
        self::assertSame('old', file_get_contents($backups[0] . '/dropped.php'));
        self::assertDirectoryExists($this->base . '/backup/Example-2-2020-01-01-000000');
    }

    public function test_a_failed_install_puts_the_old_version_back(): void
    {
        $target = $this->base . '/live/Example';

        try {
            ( new ModuleArchiveInstaller() )->replaceDirectory(
                $this->base . '/new',
                $target,
                static function (): void {
                    throw new RuntimeException('install failed');
                },
                $this->base . '/backup/Example',
            );
            self::fail('the failure must reach the caller');
        } catch (RuntimeException $e) {
            self::assertSame('install failed', $e->getMessage());
        }

        self::assertSame('old', file_get_contents($target . '/kept.php'));
        self::assertFileExists($target . '/dropped.php');
        self::assertSame(['.', '..', 'Example'], scandir($this->base . '/live'));
        self::assertDirectoryDoesNotExist($this->base . '/backup');
    }

    public function test_rotating_out_an_old_backup_removes_a_symlink_but_never_its_target(): void
    {
        mkdir($this->base . '/shared', 0o755, true);
        file_put_contents($this->base . '/shared/asset.css', 'shared');
        foreach (['2020-01-01-000000', '2020-01-02-000000', '2020-01-03-000000'] as $date) {
            mkdir($this->base . '/backup/Example-' . $date, 0o755, true);
        }
        symlink($this->base . '/shared', $this->base . '/backup/Example-2020-01-01-000000/assets');

        ( new ModuleArchiveInstaller() )->replaceDirectory(
            $this->base . '/new',
            $this->base . '/live/Example',
            static fn() => null,
            $this->base . '/backup/Example',
        );

        self::assertDirectoryDoesNotExist($this->base . '/backup/Example-2020-01-01-000000');
        self::assertSame('shared', file_get_contents($this->base . '/shared/asset.css'));
    }

    public function test_a_linked_folder_is_unlinked_not_emptied(): void
    {
        mkdir($this->base . '/shared', 0o755, true);
        file_put_contents($this->base . '/shared/asset.css', 'shared');
        symlink($this->base . '/shared', $this->base . '/link');

        ( new ModuleArchiveInstaller() )->recursiveDelete($this->base . '/link');

        self::assertFalse(is_link($this->base . '/link'));
        self::assertSame('shared', file_get_contents($this->base . '/shared/asset.css'));
    }

    public function test_a_copy_that_fails_part_way_never_swaps_in(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root reads a file without read permission');
        }
        file_put_contents($this->base . '/new/unreadable.php', 'new');
        chmod($this->base . '/new/unreadable.php', 0o000);
        $installed = false;
        $refused = null;

        try {
            ( new ModuleArchiveInstaller() )->replaceDirectory(
                $this->base . '/new',
                $this->base . '/live/Example',
                static function () use (&$installed): void {
                    $installed = true;
                },
                $this->base . '/backup/Example',
            );
        } catch (RuntimeException $e) {
            $refused = $e;
        } finally {
            chmod($this->base . '/new/unreadable.php', 0o644);
        }

        self::assertInstanceOf(RuntimeException::class, $refused);
        self::assertFalse($installed);
        self::assertSame('old', file_get_contents($this->base . '/live/Example/dropped.php'));
        self::assertSame(['.', '..', 'Example'], scandir($this->base . '/live'));
    }

    public function test_a_linked_module_is_backed_up_as_a_restorable_copy(): void
    {
        mkdir($this->base . '/shared/Example', 0o755, true);
        file_put_contents($this->base . '/shared/Example/kept.php', 'linked');
        symlink('..', $this->base . '/shared/Example/loop');
        ( new ModuleArchiveInstaller() )->recursiveDelete($this->base . '/live/Example');
        symlink('../shared/Example', $this->base . '/live/Example');

        ( new ModuleArchiveInstaller() )->replaceDirectory(
            $this->base . '/new',
            $this->base . '/live/Example',
            static fn() => null,
            $this->base . '/backup/Example',
        );

        $backups = glob($this->base . '/backup/Example-*') ?: [];
        self::assertCount(1, $backups);
        self::assertFalse(is_link($backups[0]));
        self::assertSame('linked', file_get_contents($backups[0] . '/kept.php'));
        self::assertSame('..', readlink($backups[0] . '/loop'));
        self::assertSame('linked', file_get_contents($this->base . '/shared/Example/kept.php'));
        self::assertSame('new', file_get_contents($this->base . '/live/Example/kept.php'));
        self::assertSame(['.', '..', 'Example'], scandir($this->base . '/live'));
    }
}
