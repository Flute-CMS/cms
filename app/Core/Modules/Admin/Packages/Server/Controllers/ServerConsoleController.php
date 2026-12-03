<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Admin\Packages\Server\Contracts\PanelProvider;
use Flute\Admin\Packages\Server\Services\PanelClientService;
use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Support\RconClient;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the best console transport the linked provider offers: ws, poll, rcon, link, or none.
 */
final class ServerConsoleController extends BaseController
{
    public function websocket(FluteRequest $request): Response
    {
        $server = $this->server($request);

        if ($server === null) {
            return $this->json(['success' => false], 404);
        }

        $hasRcon = trim((string) ( $server->rcon ?? '' )) !== '';
        $identifier = (string) ( $server->panel_identifier ?? '' );
        $connection = $this->connection($server);
        $provider = $connection !== null ? app(PanelProviderRegistry::class)->for($connection) : null;
        $hasKey = $connection !== null && (string) $connection->client_key !== '';

        if ($provider !== null && $hasKey && $provider->consoleTransport() === PanelProvider::CONSOLE_POLL) {
            return $this->json([
                'success' => true,
                'mode' => 'poll',
                'url' => (string) url('/admin/servers/console-log?id=' . $server->id),
            ]);
        }

        if (
            $provider !== null
            && $hasKey
            && $identifier !== ''
            && $provider->consoleTransport() === PanelProvider::CONSOLE_WEBSOCKET
        ) {
            return $this->websocketMode($connection, $identifier, $hasRcon);
        }

        if ($hasRcon) {
            return $this->json(['success' => true, 'mode' => 'rcon']);
        }

        return (
            self::linkConsole($server)
                ? $this->json(['success' => true, 'mode' => 'link'])
                : $this->json(['success' => false], 422)
        );
    }

    /**
     * GameLink as the last transport: commands are queued for the plugin's next sync, so there is no output.
     */
    public static function linkConsole(Server $server): bool
    {
        return (string) $server->connect_token !== '' && in_array('raw', LinkLiveState::actions($server->id), true);
    }

    public function log(FluteRequest $request): Response
    {
        $server = $this->server($request);

        if ($server === null) {
            return $this->json(['success' => false], 404);
        }

        $connection = $this->connection($server);
        $provider = $connection !== null ? app(PanelProviderRegistry::class)->for($connection) : null;

        if ($provider === null || $provider->consoleTransport() !== PanelProvider::CONSOLE_POLL) {
            return $this->json(['success' => false], 422);
        }

        try {
            $log = $provider->consoleLog($connection, (string) ( $server->panel_identifier ?? '' ));
        } catch (\Throwable $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()], 502);
        }

        return $this->json(['success' => true, 'log' => $log]);
    }

    public function command(FluteRequest $request): Response
    {
        $server = $this->server($request);

        if ($server === null) {
            return $this->json(['success' => false, 'error' => __('admin-server.messages.server_not_found')], 404);
        }

        $command = trim((string) $request->input('command', ''));

        if ($command === '') {
            return $this->json(['success' => false, 'error' => __('admin-server.rcon.empty_command')], 422);
        }

        $connection = $this->connection($server);
        $provider = $connection !== null ? app(PanelProviderRegistry::class)->for($connection) : null;

        if (
            $provider !== null
            && (string) $connection->client_key !== ''
            && $provider->consoleTransport() === PanelProvider::CONSOLE_POLL
        ) {
            try {
                $provider->sendCommand($connection, (string) ( $server->panel_identifier ?? '' ), $command);
            } catch (\Throwable $e) {
                ( new ServerAuditor() )->rconCommand($server, $command, false, $e->getMessage());

                return $this->json(['success' => false, 'error' => $e->getMessage()], 502);
            }
            ( new ServerAuditor() )->rconCommand($server, $command, true);

            return $this->json(['success' => true, 'output' => '']);
        }

        if (trim((string) ( $server->rcon ?? '' )) === '') {
            if (self::linkConsole($server)) {
                $delivery = app(CommandDeliveryQueue::class)->enqueueCommand($server->id, $command, 'admin');
                ( new AdminAuditRecorder() )->record('admin.server.link_command', 'server', (string) $server->id, [
                    'delivery' => $delivery->id,
                    'kind' => $delivery->kind,
                    'command' => ServerAuditor::loggable($command, null)[0],
                ]);

                return $this->json([
                    'success' => true,
                    'output' => __('admin-server.page.console_queued', ['%id%' => $delivery->id]),
                ]);
            }

            return $this->json(['success' => false, 'error' => __('admin-server.rcon.no_rcon')], 422);
        }

        try {
            $output = app(RconClient::class)->send($server, $command);
            ( new ServerAuditor() )->rconCommand($server, $command, true, $output);

            return $this->json(['success' => true, 'output' => $output]);
        } catch (\Throwable $e) {
            ( new ServerAuditor() )->rconCommand($server, $command, false, $e->getMessage());

            return $this->json(['success' => false, 'error' => $e->getMessage()], 502);
        }
    }

    private function websocketMode(PanelConnection $connection, string $identifier, bool $hasRcon): Response
    {
        $service = app(PanelClientService::class);

        try {
            $credentials = $service->websocket($connection, $identifier);
        } catch (\Throwable $e) {
            if ($hasRcon) {
                return $this->json(['success' => true, 'mode' => 'rcon']);
            }

            return $this->json(['success' => false, 'error' => $e->getMessage()], 502);
        }

        if (!$this->originAllowed($service, $credentials['socket'])) {
            return $this->json([
                'success' => true,
                'mode' => $hasRcon ? 'rcon' : 'none',
            ]);
        }

        return $this->json([
            'success' => true,
            'mode' => 'ws',
            'token' => $credentials['token'],
            'socket' => $credentials['socket'],
        ]);
    }

    private function server(FluteRequest $request): ?Server
    {
        $id = (int) $request->input('id');

        return $id > 0 ? Server::findByPK($id) : null;
    }

    private function connection(Server $server): ?PanelConnection
    {
        $connectionId = (int) ( $server->panel_connection_id ?? 0 );
        $connection = $connectionId > 0 ? PanelConnection::findByPK($connectionId) : null;

        return $connection !== null && $connection->enabled ? $connection : null;
    }

    /**
     * Wings-side Origin probe, cached per node+origin so token refreshes every
     * ~10 minutes don't re-hit the handshake endpoint.
     */
    private function originAllowed(PanelClientService $service, string $socketUrl): bool
    {
        $origin = $this->siteOrigin();
        $host = (string) parse_url($socketUrl, PHP_URL_HOST);
        $cacheKey = 'admin.wings.origin.' . md5($host . '|' . $origin);

        return (bool) cache()->callback(
            $cacheKey,
            static fn() => $service->websocketOriginAllowed($socketUrl, $origin),
            900,
        );
    }

    private function siteOrigin(): string
    {
        $url = (string) config('app.url');
        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'] ?? 'localhost';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $scheme . '://' . $host . $port;
    }
}
