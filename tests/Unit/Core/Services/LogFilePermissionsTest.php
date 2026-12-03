<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\LoggerService;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LogFilePermissionsTest extends FluteTestCase
{
    public function test_log_files_are_not_readable_by_other_accounts(): void
    {
        $dir = sys_get_temp_dir() . '/flute-logs-' . bin2hex(random_bytes(6));
        $service = new LoggerService([]);
        $service->addLogger('probe', $dir . '/probe.log');

        try {
            $service->getLogger('probe')->warning('written');

            $files = glob($dir . '/probe-*.log') ?: [];
            self::assertCount(1, $files);
            self::assertSame(0o660, fileperms($files[0]) & 0o777);
        } finally {
            ( new Filesystem() )->remove($dir);
        }
    }
}
