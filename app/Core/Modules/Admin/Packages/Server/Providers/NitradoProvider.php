<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\NitradoClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Nitrado: client_key holds the token; no polled console (live output is websocket-only), so status and power only.
 */
final class NitradoProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_NITRADO];
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(NitradoClient::class)->listServers((string) $connection->client_key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(NitradoClient::class)->power((string) $connection->client_key, $identifier, $signal);
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(NitradoClient::class)->sendCommand((string) $connection->client_key, $identifier, $command);
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        if ((string) $connection->client_key === '' || $identifier === '') {
            return null;
        }

        try {
            $facts = app(NitradoClient::class)->gameserver((string) $connection->client_key, $identifier);
        } catch (\Throwable) {
            return null;
        }

        return [
            'online' => $facts['online'],
            'state' => $facts['state'],
            'facts' => [
                'players' => $facts['players'],
                'maxPlayers' => $facts['maxPlayers'],
                'map' => $facts['map'],
                'hostname' => $facts['hostname'],
            ],
        ];
    }
}
