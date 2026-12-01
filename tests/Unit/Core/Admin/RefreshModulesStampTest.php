<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Handlers\RefreshModulesAction;
use Flute\Core\Update\Updaters\ModuleDirectoryRemover;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

final class RefreshModulesStampTest extends FluteTestCase
{
    public function test_the_stamp_changes_only_when_module_files_do(): void
    {
        $root = sys_get_temp_dir() . '/flute-modules-stamp-' . bin2hex(random_bytes(6));
        mkdir($root . '/Example', 0o755, true);
        file_put_contents($root . '/Example/module.json', '{"version":"1.0"}');
        file_put_contents($root . '/Example/Provider.php', '<?php // v1');
        touch($root . '/Example/Provider.php', 1_700_000_000);
        $stamp = static fn(): string => (string) ( new ReflectionMethod(RefreshModulesAction::class, 'stamp') )->invoke(
            null,
            $root,
        );

        try {
            $first = $stamp();
            self::assertSame($first, $stamp());

            // An FTP client may keep the old mtime: the size still tells.
            file_put_contents($root . '/Example/Provider.php', '<?php // v1.1');
            touch($root . '/Example/Provider.php', 1_700_000_000);
            $second = $stamp();
            self::assertNotSame($first, $second);

            touch($root . '/Example/Provider.php', 1_700_000_100);
            self::assertNotSame($second, $stamp());
        } finally {
            ( new ModuleDirectoryRemover() )->remove($root);
        }
    }

    /** A module folder linked to a working copy: its files are what the site runs. */
    public function test_the_stamp_follows_a_linked_module_folder(): void
    {
        $base = sys_get_temp_dir() . '/flute-modules-stamp-' . bin2hex(random_bytes(6));
        mkdir($base . '/modules', 0o755, true);
        mkdir($base . '/work/a', 0o755, true);
        mkdir($base . '/work/b', 0o755, true);
        file_put_contents($base . '/work/a/Provider.php', '<?php // a');
        file_put_contents($base . '/work/b/Provider.php', '<?php // a');
        touch($base . '/work/a/Provider.php', 1_700_000_000);
        touch($base . '/work/b/Provider.php', 1_700_000_000);
        symlink($base . '/work/a', $base . '/modules/Example');
        $stamp = static fn(): string => (string) ( new ReflectionMethod(RefreshModulesAction::class, 'stamp') )->invoke(
            null,
            $base . '/modules',
        );

        try {
            $first = $stamp();

            file_put_contents($base . '/work/a/Provider.php', '<?php // a, edited');
            $second = $stamp();
            self::assertNotSame($first, $second);

            unlink($base . '/modules/Example');
            symlink($base . '/work/b', $base . '/modules/Example');
            self::assertNotSame($second, $stamp());
        } finally {
            @unlink($base . '/modules/Example');
            ( new ModuleDirectoryRemover() )->remove($base);
        }
    }
}
