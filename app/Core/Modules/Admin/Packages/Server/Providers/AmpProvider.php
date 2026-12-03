<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\AmpClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * CubeCoders AMP: application_key is the AMP username, client_key the password; the console is polled.
 */
final class AmpProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_AMP];
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(AmpClient::class)->console(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
        );
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(AmpClient::class)->listServers(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
        );
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(AmpClient::class)->power(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
            $signal,
        );
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(AmpClient::class)->sendCommand(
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
            $status = app(AmpClient::class)->status(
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
