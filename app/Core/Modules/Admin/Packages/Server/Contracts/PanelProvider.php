<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Contracts;

use Flute\Core\Database\Entities\PanelConnection;

/**
 * A source of game servers behind a stored PanelConnection; implementations hide every wire-format difference.
 */
interface PanelProvider
{
    public const CONSOLE_NONE = 'none';

    /** Browser streams a Wings websocket (Pterodactyl/Pelican). */
    public const CONSOLE_WEBSOCKET = 'websocket';

    /** Backend polls the provider for the log buffer (MyArena); commands go through the provider. */
    public const CONSOLE_POLL = 'poll';

    /**
     * Connection type keys this provider serves (a single provider can back
     * several wire-compatible types, e.g. Pterodactyl and Pelican).
     *
     * @return list<string>
     */
    public function handles(): array;

    public function consoleTransport(): string;

    /**
     * Current console buffer (only meaningful when {@see consoleTransport()} is
     * CONSOLE_POLL).
     *
     * @throws \RuntimeException with a user-facing translated message
     */
    public function consoleLog(PanelConnection $connection, string $identifier): string;

    /**
     * One credential addresses one game server (hosting) rather than a panel exposing many.
     */
    public function isSingleServer(): bool;

    /**
     * Reports CPU/RAM/disk usage in {@see liveStatus()} (a real panel does; a
     * hosting status endpoint usually does not).
     */
    public function providesMetrics(): bool;

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game?: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(PanelConnection $connection): array;

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function power(PanelConnection $connection, string $identifier, string $signal): void;

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void;

    /**
     * Normalised live fragment, or null when the provider cannot report it.
     * `metrics` (cpu/memory/memoryLimit/disk/uptime) is present only when
     * {@see providesMetrics()} is true; `facts` (players/maxPlayers/map/hostname)
     * carries game-side data a hosting status call already knows.
     *
     * @return array{online: bool, state: string, metrics?: array<string, mixed>, facts?: array<string, mixed>}|null
     */
    public function liveStatus(PanelConnection $connection, string $identifier): ?array;
}
