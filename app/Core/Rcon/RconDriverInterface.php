<?php

declare(strict_types = 1);

namespace Flute\Core\Rcon;

interface RconDriverInterface
{
    /**
     * @param string $ip Server IP address
     * @param int $port RCON port
     * @param string $password RCON password
     * @param string $command Command to execute
     * @param int $timeout Connection timeout in seconds
     *
     * @return string Command output
     *
     * @throws \RuntimeException On connection or auth failure
     */
    public function execute(
        string $ip,
        int $port,
        #[\SensitiveParameter]
        string $password,
        string $command,
        int $timeout = 3,
    ): string;

    public function test(string $ip, int $port, #[\SensitiveParameter] string $password, int $timeout = 3): bool;
}
