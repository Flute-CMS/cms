<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\CacheManager;
use PHPUnit\Framework\TestCase;

final class CacheEpochPathTest extends TestCase
{
    private string|false $saved;

    protected function setUp(): void
    {
        $this->saved = getenv('CACHE_DIRECTORY');
    }

    protected function tearDown(): void
    {
        putenv($this->saved === false ? 'CACHE_DIRECTORY' : 'CACHE_DIRECTORY=' . $this->saved);
        unset($GLOBALS['flute_cache_epoch']);
    }

    public function test_a_run_with_its_own_cache_directory_keeps_its_own_epoch(): void
    {
        putenv('CACHE_DIRECTORY=storage/app/cache-qa1');

        self::assertStringEndsWith('/storage/app/cache-qa1.epoch', CacheManager::epochPath());
    }

    public function test_the_site_keeps_the_shared_epoch_file(): void
    {
        putenv('CACHE_DIRECTORY');
        self::assertStringEndsWith('/storage/app/cache_epoch', CacheManager::epochPath());

        putenv('CACHE_DIRECTORY=storage/app/cache/');
        self::assertStringEndsWith('/storage/app/cache_epoch', CacheManager::epochPath());
    }

    public function test_clearing_such_a_run_bumps_its_own_epoch_file(): void
    {
        $dir = sys_get_temp_dir() . '/flute-epoch-' . bin2hex(random_bytes(4));
        putenv('CACHE_DIRECTORY=' . $dir);
        require_once BASE_PATH . 'app/Helpers/Cache.php';

        try {
            self::assertSame(1, cache_bump_epoch());
            self::assertSame('1', file_get_contents($dir . '.epoch'));
        } finally {
            @unlink($dir . '.epoch');
        }
    }
}
