<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Services\CshostClient;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * CSHOST: client_key holds the per-server token, so one connection maps to one game server.
 */
final class CshostProvider extends AbstractPanelProvider
{
    public function handles(): array
    {
        return [PanelConnection::TYPE_CSHOST];
    }

    public function isSingleServer(): bool
    {
        return true;
    }

    /** Poll is the transport that routes commands through the provider; the API has no log to read back. */
    public function consoleTransport(): string
    {
        return self::CONSOLE_POLL;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return __('admin-server.panel.console_no_output');
    }

    public function listServers(PanelConnection $connection): array
    {
        return $this->client()->listServers((string) $connection->client_key);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        $this->client()->power((string) $connection->client_key, $signal);
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        $this->client()->sendCommand((string) $connection->client_key, $command);
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        if ((string) $connection->client_key === '') {
            return null;
        }

        try {
            $status = $this->client()->status((string) $connection->client_key);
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

    private function client(): CshostClient
    {
        return new CshostClient();
    }
}
