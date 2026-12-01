<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Action side of CAP_KICK. The identity is the game's native player reference; the adapter translates it.
 */
interface KicksPlayers
{
    /**
     * @throws \InvalidArgumentException on an identity of the wrong type
     * @throws \RuntimeException when the server is unreachable or unconfigured
     */
    public function kick(Server $server, IdentityRef $identity, string $reason = ''): void;
}
