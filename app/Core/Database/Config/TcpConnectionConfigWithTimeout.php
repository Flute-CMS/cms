<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Config;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use PDO;

/**
 * Sets the PDO connect timeout so unreachable hosts fail in seconds, not at max_execution_time.
 * PDO MySQL ignores a connect_timeout DSN key; only PDO::ATTR_TIMEOUT reaches the driver.
 */
final class TcpConnectionConfigWithTimeout extends TcpConnectionConfig
{
    public function __construct(
        TcpConnectionConfig $inner,
        int $connectTimeoutSeconds,
    ) {
        parent::__construct(
            $inner->database,
            $inner->host,
            $inner->port,
            $inner->charset,
            $inner->user,
            $inner->password,
            array_replace($inner->options, [PDO::ATTR_TIMEOUT => (string) $connectTimeoutSeconds]),
        );
    }
}
