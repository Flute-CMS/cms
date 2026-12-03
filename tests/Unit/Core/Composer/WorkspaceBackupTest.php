<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Composer;

use Flute\Core\Composer\WorkspaceBackup;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class WorkspaceBackupTest extends FluteTestCase
{
    public function test_clearing_vendor_unlinks_a_symlinked_package_without_touching_its_source(): void
    {
        $root = sys_get_temp_dir() . '/flute-workspace-backup-' . bin2hex(random_bytes(6));
        mkdir($root . '/source', 0o775, true);
        mkdir($root . '/vendor/flute/real', 0o775, true);
        file_put_contents($root . '/source/Module.php', '<?php');
        file_put_contents($root . '/vendor/flute/real/a.php', '<?php');
        symlink($root . '/source', $root . '/vendor/flute/linked');

        ( new WorkspaceBackup($root) )->clearDirectoryContents($root . '/vendor');

        $sourceKept = is_file($root . '/source/Module.php');
        $vendorEmpty = ( scandir($root . '/vendor') ?: [] ) === ['.', '..'];
        ( new Filesystem() )->remove($root);

        self::assertTrue($sourceKept);
        self::assertTrue($vendorEmpty);
    }
}
