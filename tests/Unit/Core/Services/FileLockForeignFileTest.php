<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\FileLockService;
use Flute\Tests\Support\FluteTestCase;

final class FileLockForeignFileTest extends FluteTestCase
{
    public function test_a_lock_file_this_account_cannot_write_is_never_replaced_while_held(): void
    {
        $file = sys_get_temp_dir() . '/flute-lock-' . bin2hex(random_bytes(6)) . '.lock';
        $held = FileLockService::acquireLock($file);
        self::assertNotFalse($held);
        $inode = fileinode($file);
        chmod($file, 0o444);

        try {
            self::assertFalse(FileLockService::acquireLock($file));
            self::assertFalse(FileLockService::acquireLockWithWait($file, 0.2));
            self::assertSame($inode, fileinode($file));
        } finally {
            FileLockService::releaseLock($held);
            chmod($file, 0o644);
            @unlink($file);
        }

        $reopened = FileLockService::acquireLock($file);
        self::assertNotFalse($reopened);
        FileLockService::releaseLock($reopened);
        @unlink($file);
    }
}
