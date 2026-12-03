<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Adds fields to `GET /link/players/{identity}`.
 * Register under `SurfaceKeys::LINK_PROFILE_CONTRIBUTOR`.
 */
interface LinkProfileContributor
{
    /** @return array<string, mixed> namespaced keys, e.g. ['vip' => ['group' => 'gold']] */
    public function contribute(Server $server, IdentityRef $identity, ?User $user): array;
}
