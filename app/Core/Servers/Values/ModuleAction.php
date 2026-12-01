<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

use Flute\Core\Database\Entities\Server;

/** Delivery defaults of an action a module declared, e.g. `example.tag`. */
final class ModuleAction
{
    /**
     * @param list<string> $requiredArgs
     * @param list<string> $games server `mod` values the action exists on; empty = any game
     */
    public function __construct(
        public readonly string $name,
        public readonly array $requiredArgs = [],
        public readonly bool $needsPlayer = false,
        public readonly ?int $ttl = null,
        public readonly bool $requireOnline = false,
        public readonly array $games = [],
    ) {
    }

    public function runsOn(Server $server): bool
    {
        return $this->games === [] || in_array(strtolower((string) $server->mod), $this->games, true);
    }
}
