<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\MyArenaClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * MyArena: client_key holds the per-server token, so one connection maps to one game server.
 */
final class MyArenaProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_MYARENA];
    }

    public function isSingleServer(): bool
    {
        return true;
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(MyArenaClient::class)->console((string) $connection->client_key);
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(MyArenaClient::class)->listServers((string) $connection->client_key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(MyArenaClient::class)->power((string) $connection->client_key, $signal);
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(MyArenaClient::class)->sendCommand((string) $connection->client_key, $command);
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        if ((string) $connection->client_key === '') {
            return null;
        }

        try {
            $status = app(MyArenaClient::class)->status((string) $connection->client_key);
        } catch (\Throwable) {
            return null;
        }

        return [
            'online' => $status['online'],
            'state' => $status['state'],
            'facts' => [
                'players' => $status['players'],
                'maxPlayers' => $status['maxPlayers'],
                'map' => $status['map'],
                'hostname' => $status['hostname'],
            ],
        ];
    }
}
