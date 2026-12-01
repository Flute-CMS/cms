<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;

/**
 * Capability model of one game. Modules ask the adapter what it can do; UI hides, not disables, what a game lacks.
 *
 * Register implementations with #[\Flute\Core\Surfaces\Attributes\GameAdapter].
 */
interface GameAdapter
{
    public const CAP_GRANT_GROUPS = 'can:grant_groups';
    public const CAP_KICK = 'can:kick';
    public const CAP_CONSOLE = 'can:console';
    public const CAP_RCON = 'can:rcon';
    public const CAP_EXECUTE_COMMANDS = 'can:execute_commands';

    /**
     * Canonical game key of this adapter (cs2, minecraft, rust, …).
     */
    public function game(): string;

    public function serves(string $game): bool;

    /** @return list<string> supported CAP_* keys */
    public function capabilities(): array;

    public function supports(string $capability): bool;

    public function availableOn(Server $server, string $capability): bool;

    /**
     * Identity type this game resolves players by; a player seen on its server lands on the same player_id.
     */
    public function identityType(): string;
}
