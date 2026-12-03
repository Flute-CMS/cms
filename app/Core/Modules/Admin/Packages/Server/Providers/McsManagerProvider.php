<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\McsManagerClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * MCSManager v10: client_key holds the user API key; CPU, RAM and disk come from the instance detail.
 */
final class McsManagerProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_MCSMANAGER];
    }

    public function providesMetrics(): bool
    {
        return true;
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(McsManagerClient::class)->console(
            $connection->baseUrl(),
            (string) $connection->client_key,
            $identifier,
        );
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(McsManagerClient::class)->listServers($connection->baseUrl(), (string) $connection->client_key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(McsManagerClient::class)->power(
            $connection->baseUrl(),
            (string) $connection->client_key,
            $identifier,
            $signal,
        );
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(McsManagerClient::class)->sendCommand(
            $connection->baseUrl(),
            (string) $connection->client_key,
            $identifier,
            $command,
        );
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        if ((string) $connection->client_key === '' || $identifier === '') {
            return null;
        }

        try {
            $status = app(McsManagerClient::class)->status(
                $connection->baseUrl(),
                (string) $connection->client_key,
                $identifier,
            );
        } catch (\Throwable) {
            return null;
        }

        return [
            'online' => $status['online'],
            'state' => $status['state'],
            'metrics' => [
                'cpu' => $status['cpu'],
                'memory' => $status['memory'],
                'memoryLimit' => 0,
                'disk' => $status['disk'],
                'uptime' => 0,
            ],
            'facts' => [
                'players' => $status['players'],
                'maxPlayers' => $status['maxPlayers'],
                'map' => '',
                'hostname' => '',
            ],
        ];
    }
}
