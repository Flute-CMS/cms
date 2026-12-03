<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * PufferPanel v3 API. Docs: https://github.com/pufferpanel/pufferpanel
 * Auth: client_credentials at /oauth2/token, then Bearer on /api/... calls.
 * Console read is { epoch, logs (base64) }; a command is sent as the raw request body; status is { running, installing }.
 *
 * v2 installs differ (/proxy/daemon/... and servers.* scopes) — this targets v3.
 */
final class PufferPanelClient
{
    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $baseUrl, string $clientId, string $clientSecret): array
    {
        $token = $this->token($baseUrl, $clientId, $clientSecret);

        $servers = [];
        $page = 1;

        do {
            $response = $this->request($baseUrl, $token, 'GET', '/api/servers', [
                'query' => ['page' => $page, 'limit' => 100],
            ]);
            $json = json_decode((string) $response->getBody(), true);
            $rows = is_array($json) && is_array($json['servers'] ?? null) ? $json['servers'] : [];

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = (string) ( $row['id'] ?? '' );
                $node = is_array($row['node'] ?? null) ? $row['node'] : [];
                $ip = trim((string) ( $node['publicHost'] ?? $row['ip'] ?? '' ));
                if ($id === '' || $ip === '' || $ip === '0.0.0.0') {
                    $ip = trim((string) ( $row['ip'] ?? '' ));
                }
                if ($id === '') {
                    continue;
                }
                $servers[] = [
                    'external_id' => $id,
                    'identifier' => $id,
                    'name' => (string) ( $row['name'] ?? $id ),
                    'ip' => $ip,
                    'port' => (int) ( $row['port'] ?? 0 ),
                    'suspended' => false,
                    'game' => self::mapGame((string) ( $row['type'] ?? '' )),
                ];
            }

            $total = (int) ( $json['paging']['total'] ?? count($servers) );
            $page++;
        } while ($rows !== [] && count($servers) < $total && $page <= 10);

        return $servers;
    }

    /**
     * @return array{online: bool, state: string}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $baseUrl, string $clientId, string $clientSecret, string $id): array
    {
        $token = $this->token($baseUrl, $clientId, $clientSecret);
        $response = $this->request($baseUrl, $token, 'GET', '/api/servers/' . rawurlencode($id) . '/status');
        $json = json_decode((string) $response->getBody(), true);

        $installing = (bool) ( is_array($json) ? $json['installing'] ?? false : false );
        $running = (bool) ( is_array($json) ? $json['running'] ?? false : false );

        return [
            'online' => $running,
            'state' => $installing ? 'starting' : ( $running ? 'running' : 'offline' ),
        ];
    }

    public function power(string $baseUrl, string $clientId, string $clientSecret, string $id, string $signal): void
    {
        $action = match ($signal) {
            'start' => 'start',
            'stop' => 'stop',
            'restart' => 'restart',
            'kill' => 'kill',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $token = $this->token($baseUrl, $clientId, $clientSecret);
        $this->request($baseUrl, $token, 'POST', '/api/servers/' . rawurlencode($id) . '/' . $action);
    }

    public function sendCommand(
        string $baseUrl,
        string $clientId,
        string $clientSecret,
        string $id,
        string $command,
    ): void {
        $token = $this->token($baseUrl, $clientId, $clientSecret);
        $this->request($baseUrl, $token, 'POST', '/api/servers/' . rawurlencode($id) . '/console', [
            'headers' => ['Content-Type' => 'text/plain'],
            'body' => $command,
        ]);
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $baseUrl, string $clientId, string $clientSecret, string $id): string
    {
        $token = $this->token($baseUrl, $clientId, $clientSecret);
        $response = $this->request($baseUrl, $token, 'GET', '/api/servers/' . rawurlencode($id) . '/console');
        $json = json_decode((string) $response->getBody(), true);
        $logs = (string) ( is_array($json) ? $json['logs'] ?? '' : '' );

        return $logs !== '' ? (string) base64_decode($logs, true) : '';
    }

    public static function mapGame(string $type): string
    {
        $type = strtolower(trim($type));

        return match (true) {
            str_contains($type, 'minecraft') => 'minecraft',
            str_contains($type, 'cs2'), str_contains($type, 'csgo') => '730',
            str_contains($type, 'rust') => '252490',
            str_contains($type, 'garrys'), str_contains($type, 'gmod') => '4000',
            str_contains($type, 'tf2') => '440',
            default => '',
        };
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    private function token(string $baseUrl, string $clientId, string $clientSecret): string
    {
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);

        if ($clientId === '' || $clientSecret === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $base = $this->base($baseUrl);
        $client = PanelHttp::client(['timeout' => 10, 'connect_timeout' => 6, 'http_errors' => false]);

        try {
            $response = $client->post($base . '/oauth2/token', [
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ],
            ]);
        } catch (ConnectException) {
            throw new \RuntimeException(__('admin-server.import.errors.unreachable'));
        } catch (RequestException) {
            throw new \RuntimeException(__('admin-server.import.errors.request_failed'));
        }

        $json = json_decode((string) $response->getBody(), true);
        $token = is_array($json) ? (string) ( $json['access_token'] ?? '' ) : '';

        if ($token === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.unauthorized_client'));
        }

        return $token;
    }

    /**
     * @param array<string, mixed> $options
     * @throws \RuntimeException with a user-facing translated message
     */
    private function request(
        string $baseUrl,
        string $token,
        string $method,
        string $path,
        array $options = [],
    ): \Psr\Http\Message\ResponseInterface {
        $client = PanelHttp::client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
        ]);

        try {
            $response = $client->request($method, $this->base($baseUrl) . $path, $options);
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

    private function base(string $baseUrl): string
    {
        $base = rtrim(trim($baseUrl), '/');

        if (!preg_match('~^https?://[^\s/]+~i', $base)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_url'));
        }

        return $base;
    }
}
