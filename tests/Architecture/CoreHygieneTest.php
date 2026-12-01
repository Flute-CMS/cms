<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Ratchets for engine-wide rules that are cheap to regress silently.
 */
final class CoreHygieneTest extends FluteTestCase
{
    public function test_every_core_php_file_declares_strict_types(): void
    {
        $missing = [];
        foreach (ProjectFiles::under(self::projectPath('app/Core')) as $file) {
            $path = str_replace('\\', '/', $file);
            if (
                !str_ends_with($path, '.php')
                || str_ends_with($path, '.blade.php')
                // Entities, views, lang arrays and released migrations are documented exceptions (app/AGENTS.md).
                || preg_match('#/(Entities|views|lang|Database/Migrations)/#', $path)
                || str_ends_with($path, '/Support/CoerciveCall.php')
            ) {
                continue;
            }
            if (!str_contains((string) file_get_contents($path), 'declare(strict_types = 1);')) {
                $missing[] = substr($path, strlen(self::projectPath('')) + 1);
            }
        }

        self::assertSame([], $missing, "Add `declare(strict_types = 1);` to:\n" . implode("\n", $missing));
    }

    public function test_tracked_app_config_ships_safe_defaults(): void
    {
        $app = require self::projectPath('config/app.php');

        // Environment values (key, debug) belong in config-dev/app.php, which is git-ignored.
        self::assertSame('', $app['key'], 'config/app.php must not ship an encryption key');
        self::assertFalse($app['debug'], 'config/app.php must ship debug=false');
        self::assertFalse($app['development_mode'], 'config/app.php must ship development_mode=false');
    }

    public function test_backup_disk_is_not_the_public_disk(): void
    {
        $fs = require self::projectPath('config/filesystems.php');

        self::assertNotSame('local', $fs['backup_disk'] ?? 'local', 'backups must not land in public/');
    }

    /** Those addresses belong to the 1.x platform and answer with packages that break a 2.0 site. */
    public function test_the_engine_never_calls_the_1x_platform(): void
    {
        $v1 = '~\bapi/(?:external|updates|engine-updates|engine/download|download|crash-reports|modules-check|license-check)(?![\w-])~i';
        $files = [self::projectPath('public/index.php'), self::projectPath('index.php')];
        foreach (['app/Core', 'app/Helpers', 'app/Themes/standard', 'bootstrap', 'config', 'setup'] as $dir) {
            array_push($files, ...ProjectFiles::under(self::projectPath($dir)));
        }

        $found = [];
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match($v1, $source) !== 1) {
                continue;
            }
            foreach (token_get_all($source) as $token) {
                if (
                    is_array($token)
                    && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)
                    && preg_match($v1, $token[1]) === 1
                ) {
                    $found[] = substr($file, strlen(self::projectPath('')) + 1) . ':' . $token[2];
                }
            }
        }

        self::assertSame([], $found, "The platform is spoken to through /v2 only:\n" . implode("\n", $found));
    }
}
