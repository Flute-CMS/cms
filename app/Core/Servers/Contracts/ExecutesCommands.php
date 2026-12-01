<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;

/**
 * Action side of CAP_RCON / CAP_CONSOLE / CAP_EXECUTE_COMMANDS. Callers check supports() before invoking.
 */
interface ExecutesCommands
{
    /**
     * @throws \RuntimeException when the server is unreachable or unconfigured
     */
    public function execute(Server $server, string $command): string;
}
