<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Gives and takes a server's groups in a way of its own (a console command, the database of an admin plugin),
 * in place of the plugin and the game adapter. Register under `SurfaceKeys::GROUP_CARRIER`.
 */
interface GroupCarrier
{
    /**
     * Asked for every server a list shows: no network, no query per call.
     *
     * @param ?string $group null = does it give any group of the server; a name = this one. A carrier that
     *     answers false for a group leaves it to the plugin or the game adapter
     */
    public function carries(Server $server, ?string $group = null): bool;

    /**
     * @param ?DateTimeImmutable $until null = for good
     * @throws \RuntimeException in words an administrator reads; nothing was given
     */
    public function add(
        Server $server,
        IdentityRef $player,
        string $group,
        ?DateTimeImmutable $until,
        ?string $name,
    ): void;

    /** Taking a group the player does not hold is not an error. */
    public function remove(Server $server, IdentityRef $player, string $group): void;
}
