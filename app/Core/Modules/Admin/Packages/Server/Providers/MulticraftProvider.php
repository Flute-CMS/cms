<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\MulticraftClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Multicraft: application_key is the API username, client_key the API key; the console is polled.
 */
final class MulticraftProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_MULTICRAFT];
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(MulticraftClient::class)->console(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
        );
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(MulticraftClient::class)->listServers(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
        );
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(MulticraftClient::class)->power(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
            $signal,
        );
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(MulticraftClient::class)->sendCommand(
            $connection->baseUrl(),
            (string) $connection->application_key,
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
            $status = app(MulticraftClient::class)->status(
                $connection->baseUrl(),
                (string) $connection->application_key,
                (string) $connection->client_key,
                $identifier,
            );
        } catch (\Throwable) {
            return null;
        }

        return [
            'online' => $status['online'],
            'state' => $status['state'],
            'facts' => [
                'players' => $status['players'],
                'maxPlayers' => $status['maxPlayers'],
                'map' => '',
                'hostname' => '',
            ],
        ];
    }
}
