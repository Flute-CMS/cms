<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\GameApClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * GameAP: client_key holds a personal access token; the console is polled (GET/POST /console).
 */
final class GameApProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_GAMEAP];
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(GameApClient::class)->console($connection->baseUrl(), (string) $connection->client_key, $identifier);
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(GameApClient::class)->listServers($connection->baseUrl(), (string) $connection->client_key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(GameApClient::class)->power($connection->baseUrl(), (string) $connection->client_key, $identifier, $signal);
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(GameApClient::class)->sendCommand(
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
            $status = app(GameApClient::class)->status(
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
            'facts' => [
                'players' => $status['players'],
                'maxPlayers' => $status['maxPlayers'],
                'map' => $status['map'],
                'hostname' => $status['hostname'],
            ],
        ];
    }
}
