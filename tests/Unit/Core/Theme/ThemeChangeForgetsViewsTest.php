<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Template\CachingViewFinder;
use Flute\Core\Theme\ThemeCacheKeys;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ThemeChangeForgetsViewsTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_changed_theme_makes_every_remembered_view_path_stale(): void
    {
        defined('BASE_PATH')
            || define('BASE_PATH', sys_get_temp_dir() . '/flute-epoch-' . bin2hex(random_bytes(4)) . '/');
        require_once dirname(__DIR__, 4) . '/app/Helpers/Utils.php';

        $file = storage_path(CachingViewFinder::EPOCH_FILE);
        @mkdir(dirname($file), recursive: true);
        touch($file, time() - 100);
        clearstatcache(true, $file);
        $before = filemtime($file);

        ThemeCacheKeys::flushAll();

        clearstatcache(true, $file);
        self::assertGreaterThan($before, filemtime($file));
    }
}
