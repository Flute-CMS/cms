<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\Driver\MySQL\MySQLDriver;
use Cycle\Database\Driver\PDOInterface;
use PDO;

final class EphemeralMySQLDriver extends MySQLDriver
{
    // Bounds a host that accepts TCP and then stays silent; long enough for a slow read of a big source base.
    private const READ_TIMEOUT_SECONDS = 30;

    protected function createPDO(): PDO|PDOInterface
    {
        // mysqlnd copies this setting into each new connection, including reconnects.
        $option = 'mysqlnd.net_read_timeout';
        $seconds = (int) ( $this->config->options['readTimeout'] ?? self::READ_TIMEOUT_SECONDS );
        $previous = ini_set($option, (string) $seconds);

        try {
            return parent::createPDO();
        } finally {
            if ($previous !== false) {
                ini_set($option, $previous);
            }
        }
    }
}
