<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\PufferPanelClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * PufferPanel v3: application_key is the OAuth2 client id, client_key the secret; the console is polled.
 */
final class PufferPanelProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_PUFFERPANEL];
    }

    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return app(PufferPanelClient::class)->console(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
        );
    }

    public function listServers(PanelConnection $connection): array
    {
        return app(PufferPanelClient::class)->listServers(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
        );
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        app(PufferPanelClient::class)->power(
            $connection->baseUrl(),
            (string) $connection->application_key,
            (string) $connection->client_key,
            $identifier,
            $signal,
        );
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        app(PufferPanelClient::class)->sendCommand(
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
            $status = app(PufferPanelClient::class)->status(
                $connection->baseUrl(),
                (string) $connection->application_key,
                (string) $connection->client_key,
                $identifier,
            );
        } catch (\Throwable) {
            return null;
        }

        return ['online' => $status['online'], 'state' => $status['state']];
    }
}
