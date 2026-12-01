<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class VendorInstallerComposerLockTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        require_once self::projectPath('bootstrap/vendor-installer.php');
        $this->base = sys_get_temp_dir() . '/flute-vendor-lock-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app', 0o755, true);
        mkdir($this->base . 'storage/composer', 0o755, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_no_step_runs_while_a_composer_run_holds_its_lock(): void
    {
        self::assertSame([], flute_vendor_requirements($this->base));

        $lock = fopen($this->base . 'storage/composer/lock', 'c+');
        self::assertNotFalse($lock);
        self::assertTrue(flock($lock, LOCK_EX));

        // flock() is per open file description: a second handle in this process is refused as another process would be.
        $state = flute_vendor_tick($this->base);

        flock($lock, LOCK_UN);
        fclose($lock);

        self::assertSame('resolve', $state['phase']);
        self::assertNull($state['error']);
        self::assertFileDoesNotExist(flute_vendor_state_file($this->base));
    }
}
