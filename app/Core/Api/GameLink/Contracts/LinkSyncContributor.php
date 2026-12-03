<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Contracts;

use Flute\Core\Database\Entities\Server;

/**
 * Adds keys to the `data` object of every sync response; register under `SurfaceKeys::LINK_SYNC_CONTRIBUTOR`.
 * Runs on every heartbeat: keep it cheap (cache what you read).
 */
interface LinkSyncContributor
{
    /**
     * @param array<string, mixed> $state the heartbeat just received ({@see \Flute\Core\Api\GameLink\LinkLiveState})
     * @return array<string, mixed> namespaced keys, e.g. ['example.announcements' => [...]]
     */
    public function contribute(Server $server, array $state): array;
}
