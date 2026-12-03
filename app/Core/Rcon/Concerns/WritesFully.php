<?php

declare(strict_types = 1);

namespace Flute\Core\Rcon\Concerns;

use RuntimeException;

trait WritesFully
{
    /**
     * A short write must fail loudly: a command the server never got would otherwise read as delivered.
     *
     * @param resource $socket
     */
    private function writeAll($socket, string $bytes): void
    {
        $total = strlen($bytes);
        $written = 0;

        while ($written < $total) {
            $sent = @fwrite($socket, substr($bytes, $written));

            if ($sent === false || $sent === 0) {
                throw new RuntimeException('RCON write failed: the connection dropped before the command was sent');
            }

            $written += $sent;
        }
    }
}
