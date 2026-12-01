<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Core\Database\Entities\PanelConnection;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * Client-API calls for a linked Pterodactyl/Pelican server; needs the client key, not the application key.
 */
final class PanelClientService
{
    /**
     * @return array{state: string, cpu: float, memory: int, memoryLimit: int, disk: int, uptime: int}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function resources(PanelConnection $connection, string $identifier): array
    {
        $response = $this->request(
            $connection,
            'GET',
            '/api/client/servers/' . rawurlencode($identifier) . '/resources',
        );

        $json = json_decode((string) $response->getBody(), true);
        $attr = is_array($json) ? $json['attributes'] ?? [] : [];
        $res = is_array($attr['resources'] ?? null) ? $attr['resources'] : [];

        return [
            'state' => (string) ( $attr['current_state'] ?? 'unknown' ),
            'cpu' => (float) ( $res['cpu_absolute'] ?? 0 ),
            'memory' => (int) ( $res['memory_bytes'] ?? 0 ),
            'memoryLimit' => (int) ( $res['memory_limit_bytes'] ?? 0 ),
            'disk' => (int) ( $res['disk_bytes'] ?? 0 ),
            'uptime' => (int) ( $res['uptime'] ?? 0 ),
        ];
    }

    /**
     * Short-lived websocket credentials for the browser to connect straight to Wings; the API key stays server-side.
     *
     * @return array{token: string, socket: string}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function websocket(PanelConnection $connection, string $identifier): array
    {
        $response = $this->request(
            $connection,
            'GET',
            '/api/client/servers/' . rawurlencode($identifier) . '/websocket',
        );

        $json = json_decode((string) $response->getBody(), true);
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
        $token = (string) ( $data['token'] ?? '' );
        $socket = (string) ( $data['socket'] ?? '' );

        if ($token === '' || $socket === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_websocket'));
        }

        return ['token' => $token, 'socket' => $socket];
    }

    /**
     * Whether Wings accepts a websocket from $origin. Cross-origin consoles need the site in Wings allowed_origins.
     * Replays the WS handshake server-side and looks for 101; no token needed, since Wings checks Origin before auth.
     */
    public function websocketOriginAllowed(string $socketUrl, string $origin): bool
    {
        $httpUrl = preg_replace('/^ws/', 'http', $socketUrl);

        if (!is_string($httpUrl) || $httpUrl === '') {
            return false;
        }

        $client = PanelHttp::client([
            'timeout' => 6,
            'connect_timeout' => 4,
            'http_errors' => false,
        ]);

        try {
            $response = $client->request('GET', $httpUrl, [
                'headers' => [
                    'Connection' => 'Upgrade',
                    'Upgrade' => 'websocket',
                    'Sec-WebSocket-Version' => '13',
                    'Sec-WebSocket-Key' => base64_encode(random_bytes(16)),
                    'Origin' => $origin,
                ],
            ]);
        } catch (\Throwable) {
            return false;
        }

        return $response->getStatusCode() === 101;
    }

    /**
     * Startup variables (env to value); the integration scan reads RCON and SERVERCFG from here.
     *
     * @return array<string, string>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function startupVariables(PanelConnection $connection, string $identifier): array
    {
        $response = $this->request($connection, 'GET', '/api/client/servers/' . rawurlencode($identifier) . '/startup');

        $json = json_decode((string) $response->getBody(), true);
        $items = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];

        $variables = [];
        foreach ($items as $item) {
            $attr = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];
            $name = (string) ( $attr['env_variable'] ?? '' );
            if ($name !== '') {
                $variables[$name] = (string) ( $attr['server_value'] ?? '' );
            }
        }

        return $variables;
    }

    public function sendCommand(PanelConnection $connection, string $identifier, string $command): void
    {
        $this->request($connection, 'POST', '/api/client/servers/' . rawurlencode($identifier) . '/command', [
            'command' => $command,
        ]);
    }

    public function power(PanelConnection $connection, string $identifier, string $signal): void
    {
        if (!in_array($signal, ['start', 'stop', 'restart', 'kill'], true)) {
            throw new \RuntimeException(__('admin-server.panel.errors.bad_signal'));
        }

        $this->request($connection, 'POST', '/api/client/servers/' . rawurlencode($identifier) . '/power', [
            'signal' => $signal,
        ]);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(
        PanelConnection $connection,
        string $method,
        string $path,
        ?array $body = null,
    ): \Psr\Http\Message\ResponseInterface {
        $key = trim((string) $connection->client_key);

        if ($key === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $client = PanelHttp::client([
            'timeout' => 8,
            'connect_timeout' => 5,
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $key,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ]);

        try {
            $response = $client->request(
                $method,
                $connection->baseUrl() . $path,
                $body !== null ? ['json' => $body] : [],
            );
        } catch (ConnectException) {
            throw new \RuntimeException(__('admin-server.import.errors.unreachable'));
        } catch (RequestException) {
            throw new \RuntimeException(__('admin-server.import.errors.request_failed'));
        }

        $status = $response->getStatusCode();

        if ($status === 401 || $status === 403) {
            throw new \RuntimeException(__('admin-server.panel.errors.unauthorized_client'));
        }

        if ($status === 404) {
            throw new \RuntimeException(__('admin-server.panel.errors.server_not_found'));
        }

        if ($status >= 400) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_response', ['%code%' => $status]));
        }

        return $response;
    }
}
