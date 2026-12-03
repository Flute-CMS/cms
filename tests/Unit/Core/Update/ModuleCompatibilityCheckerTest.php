<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Flute\Core\Update\Updaters\ModuleDirectoryRemover;
use Flute\Tests\Support\FluteTestCase;

final class ModuleCompatibilityCheckerTest extends FluteTestCase
{
    public function test_php_constraints_use_composer_semver_syntax(): void
    {
        $checker = new ModuleCompatibilityChecker();

        self::assertTrue($checker->checkPhpVersion('^8.2'));
        self::assertTrue($checker->satisfiesVersionConstraint('1.0.0', '0.9.0'));
        self::assertFalse($checker->checkPhpVersion('>=999.0'));
        self::assertFalse($checker->checkPhpVersion('not a version constraint'));
    }

    public function test_rollback_cleanup_removes_symlink_without_traversing_target_directory(): void
    {
        $base = $this->tempBase();
        $outside = $base . 'outside';
        $module = $base . 'module';
        mkdir($outside, 0o777, true);
        mkdir($module, 0o777, true);
        file_put_contents($outside . '/keep.txt', 'must survive');

        if (!@symlink($outside, $module . '/linked-dir')) {
            self::markTestSkipped('Directory symlinks are not available in this environment.');
        }

        self::assertTrue(( new ModuleDirectoryRemover() )->remove($module));
        self::assertFileExists($outside . '/keep.txt');
        self::assertDirectoryDoesNotExist($module);
    }

    private function tempBase(): string
    {
        return str_replace(
            '\\',
            '/',
            sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'flute-module-checker-'
            . bin2hex(random_bytes(6))
            . DIRECTORY_SEPARATOR,
        );
    }
}
