<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\PanelClientService;
use Flute\Admin\Packages\Server\Services\PanelImportService;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Pterodactyl and the wire-compatible Pelican panel; exposes CPU, RAM and disk metrics.
 */
final class PterodactylProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_PTERODACTYL, PanelConnection::TYPE_PELICAN];
    }

    public function providesMetrics(): bool
    {
        return true;
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_WEBSOCKET;
    }

    public function listServers(PanelConnection $connection): array
    {
        $key = (string) $connection->application_key !== ''
            ? (string) $connection->application_key
            : (string) $connection->client_key;

        return app(PanelImportService::class)->fetchServers($connection->baseUrl(), $key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(PanelClientService::class)->power($connection, $identifier, $signal);
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(PanelClientService::class)->sendCommand($connection, $identifier, $command);
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        if ((string) $connection->client_key === '' || $identifier === '') {
            return null;
        }

        try {
            $resources = app(PanelClientService::class)->resources($connection, $identifier);
        } catch (\Throwable) {
            return null;
        }

        return [
            'online' => in_array($resources['state'], ['running', 'starting'], true),
            'state' => $resources['state'],
            'metrics' => [
                'cpu' => round($resources['cpu'], 1),
                'memory' => $resources['memory'],
                'memoryLimit' => $resources['memoryLimit'],
                'disk' => $resources['disk'],
                'uptime' => $resources['uptime'],
            ],
        ];
    }
}
