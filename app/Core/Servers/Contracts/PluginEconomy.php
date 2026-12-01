<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;

/** Balances live in a database the site reaches, so writes land at once: the player may be offline, the server without GameLink. */
interface PluginEconomy
{
    /** The message of the refusal while the plugin holds the player's balance in game: the write waits until he leaves. */
    public const PLAYER_IN_GAME = 'player_in_game';

    /** The `DatabaseConnection.integration` the plugin's tables are reached through on a server. */
    public function integration(): string;

    /**
     * @param ?string $currency the plugin's own name of a currency; null = its main one
     * @throws \Throwable nothing was written; the message becomes the delivery's `last_error`
     */
    public function deposit(
        Server $server,
        DatabaseInterface $db,
        IdentityRef $player,
        int $amount,
        ?string $currency,
    ): void;

    /** Takes at most what the player has: a balance never goes below zero. */
    public function withdraw(
        Server $server,
        DatabaseInterface $db,
        IdentityRef $player,
        int $amount,
        ?string $currency,
    ): void;
}
