<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\StoragePermissionFixer;
use Flute\Tests\Support\FluteTestCase;

final class StoragePermissionFixerTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Needs a POSIX filesystem.');
        }

        $this->base = sys_get_temp_dir() . '/flute-perms-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->base . 'app/Themes', 0o755, true);
        chmod($this->base . 'app/Themes', 0o555);
    }

    protected function tearDown(): void
    {
        ( new \ReflectionProperty(StoragePermissionFixer::class, 'root') )->setValue(null, null);
        @chmod($this->base . 'app/Themes', 0o755);
        exec('rm -rf ' . escapeshellarg($this->base));

        parent::tearDown();
    }

    public function test_no_directory_it_creates_or_repairs_is_world_writable(): void
    {
        StoragePermissionFixer::ensurePermissions($this->base);

        self::assertSame(0o775, $this->mode('storage/app/cache/locks'));
        self::assertSame(0o775, $this->mode('app/Modules'));
        self::assertSame(0o070, $this->mode('app/Themes') & 0o072, 'group-writable, not world-writable');
        self::assertSame(0o775, $this->mode('config'));
        self::assertSame(0o664, $this->mode('storage/app/cache/.perms_checked'));

        StoragePermissionFixer::fixAfterModuleAction($this->base);

        self::assertSame(0o775, $this->mode('storage/app/cache'));
        self::assertSame(0o775, $this->mode('storage/app/cache/locks'));
    }

    public function test_a_folder_left_world_writable_is_reported_and_kept_from_the_console(): void
    {
        StoragePermissionFixer::ensurePermissions($this->base);
        chmod($this->base . 'storage/logs', 0o777);
        @unlink($this->base . 'storage/app/cache/.perms_checked');

        StoragePermissionFixer::ensurePermissions($this->base);

        self::assertSame(0o777, $this->mode('storage/logs'), 'the console user is not the one the site writes as');
        self::assertSame(
            'world_writable',
            StoragePermissionFixer::getPermissionProblems($this->base)['storage/logs'] ?? null,
        );
    }

    /** The owner of storage/ is not proof of who serves the site: a web user writing through the world bit keeps it. */
    public function test_root_leaves_the_world_bit_of_a_folder_it_does_not_own_and_checks_again(): void
    {
        StoragePermissionFixer::ensurePermissions($this->base);
        chmod($this->base . 'storage/logs', 0o777);
        @unlink($this->base . 'storage/app/cache/.perms_checked');
        ( new \ReflectionProperty(StoragePermissionFixer::class, 'root') )->setValue(null, true);

        StoragePermissionFixer::ensurePermissions($this->base);

        self::assertSame(0o777, $this->mode('storage/logs'));
        self::assertFileDoesNotExist($this->base . 'storage/app/cache/.perms_checked');
    }

    public function test_only_an_owner_that_can_write_may_drop_the_world_bit(): void
    {
        $dir = $this->base . 'open';
        mkdir($dir);
        $me = (int) fileowner($dir);

        chmod($dir, 0o777);
        self::assertTrue(StoragePermissionFixer::tightenable($dir, $me));
        self::assertFalse(StoragePermissionFixer::tightenable($dir, $me + 1), 'someone else owns it');
        self::assertFalse(StoragePermissionFixer::tightenable($dir, null));

        chmod($dir, 0o577);
        self::assertFalse(
            StoragePermissionFixer::tightenable($dir, $me),
            'the owner could not write without the world bit',
        );

        chmod($dir, 0o775);
        self::assertFalse(StoragePermissionFixer::tightenable($dir, $me), 'nothing to drop');
    }

    public function test_a_new_folder_takes_the_owner_of_its_parent_unless_that_is_root_root(): void
    {
        $parent = $this->base . 'storage';
        mkdir($parent, 0o775, true);

        self::assertSame(
            [fileowner($parent), filegroup($parent)],
            StoragePermissionFixer::inheritedOwner($parent . '/views'),
        );
        if (fileowner('/') === 0 && filegroup('/') === 0) {
            self::assertNull(StoragePermissionFixer::inheritedOwner('/zz-new'));
        }
    }

    public function test_without_posix_the_effective_user_is_read_from_a_new_file(): void
    {
        if (!function_exists('posix_geteuid')) {
            self::markTestSkipped('Needs posix to compare with.');
        }

        self::assertSame(posix_geteuid(), StoragePermissionFixer::probedUid());
    }

    private function mode(string $path): int
    {
        clearstatcache();

        return (int) fileperms($this->base . $path) & 0o777;
    }
}
