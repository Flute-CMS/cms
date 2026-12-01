<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Flute\Core\Database\Config\TcpConnectionConfigWithTimeout;
use Flute\Tests\Support\FluteTestCase;
use PDO;

final class TcpConnectionConfigWithTimeoutTest extends FluteTestCase
{
    public function test_sets_the_pdo_connect_timeout_and_keeps_the_dsn_and_options(): void
    {
        $inner = new TcpConnectionConfig('flute', '127.0.0.1', 3308, options: [
            PDO::ATTR_TIMEOUT => 30,
            PDO::ATTR_PERSISTENT => false,
        ]);
        $wrapped = new TcpConnectionConfigWithTimeout($inner, 4);

        self::assertSame('4', $wrapped->getOptions()[PDO::ATTR_TIMEOUT]);
        self::assertFalse($wrapped->getOptions()[PDO::ATTR_PERSISTENT]);
        self::assertSame($inner->getDsn(), $wrapped->getDsn());
        self::assertStringNotContainsString('connect_timeout', $wrapped->getDsn());
    }
}
