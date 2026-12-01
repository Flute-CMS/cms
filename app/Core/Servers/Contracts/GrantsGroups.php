<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Action side of CAP_GRANT_GROUPS. Group names are the game's own, from groups(); modules never hardcode them.
 */
interface GrantsGroups
{
    /**
     * Group names that exist on this server.
     *
     * @return list<string>
     * @throws \RuntimeException when the admin store is unreachable
     */
    public function groups(Server $server): array;

    /** @return list<string> groups the identity currently holds */
    public function groupsOf(Server $server, IdentityRef $identity): array;

    /**
     * @throws \InvalidArgumentException on unknown group / wrong identity type
     * @throws \RuntimeException when the admin store is unreachable
     */
    public function grant(Server $server, IdentityRef $identity, string $group, ?string $displayName = null): void;

    /**
     * Revoking a group the identity does not hold is a no-op, not an error.
     */
    public function revoke(Server $server, IdentityRef $identity, string $group): void;
}
