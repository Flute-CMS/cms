<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\Adapters\LinkGameAdapter;
use Flute\Core\Servers\Contracts\GameAdapter;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Maps servers.mod to a GameAdapter: the first adapter whose serves() accepts the value wins; registry order decides ties.
 */
final class GameAdapterResolver
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly ServerConnectTokenService $tokens,
        private readonly CommandDeliveryQueue $queue,
        private readonly LinkIdentity $identities,
    ) {
    }

    public function forGame(string $game): ?GameAdapter
    {
        $game = strtolower(trim($game));
        if ($game === '') {
            return null;
        }

        foreach ($this->all() as $adapter) {
            if ($adapter->serves($game)) {
                return $adapter;
            }
        }

        return null;
    }

    /** A server with a GameLink token gets the link adapter (queued actions) over the game's own. */
    public function forServer(Server $server): ?GameAdapter
    {
        $base = $this->forGame($server->mod);

        if ($this->tokens->hasToken($server)) {
            return new LinkGameAdapter($base, $server->mod, $this->queue, $this->identities->typeForGame($server->mod));
        }

        return $base;
    }

    /** @return list<GameAdapter> */
    public function all(): array
    {
        return $this->registry->providersAs(SurfaceKeys::GAME_ADAPTER, GameAdapter::class);
    }
}
