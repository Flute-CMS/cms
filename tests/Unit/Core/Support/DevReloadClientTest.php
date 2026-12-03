<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\DevReloadStampScanner;
use Flute\Tests\Support\FluteTestCase;

final class DevReloadClientTest extends FluteTestCase
{
    public function test_only_local_networks_and_debug_ips_get_the_reload_stamp(): void
    {
        self::assertTrue(DevReloadStampScanner::clientAllowed('127.0.0.1', []));
        self::assertTrue(DevReloadStampScanner::clientAllowed('::1', []));
        self::assertTrue(DevReloadStampScanner::clientAllowed('192.168.1.20', []));
        self::assertTrue(DevReloadStampScanner::clientAllowed('172.18.0.5', []));

        self::assertFalse(DevReloadStampScanner::clientAllowed('8.8.8.8', []));
        self::assertFalse(DevReloadStampScanner::clientAllowed('2001:4860:4860::8888', []));
        self::assertFalse(DevReloadStampScanner::clientAllowed('', []));
        self::assertTrue(DevReloadStampScanner::clientAllowed('8.8.8.8', ['8.8.8.8']));
    }
}
