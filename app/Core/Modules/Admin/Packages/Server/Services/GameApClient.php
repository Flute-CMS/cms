<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * GameAP v4 API (base: panel URL + /api). Docs: https://github.com/gameap/gameap
 * Auth: personal access token id|secret as Bearer. Power actions are async gdaemon tasks; the console is polled over REST.
 */
final class GameApClient
{
    private const MAX_PAGES = 10;

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $baseUrl, string $token): array
    {
        $servers = [];
        $page = 1;

        do {
            $response = $this->request($baseUrl, $token, 'GET', '/servers', [
                'query' => ['page[size]' => 100, 'page[number]' => $page],
            ]);

            $json = json_decode((string) $response->getBody(), true);
            $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : null;

            if ($data === null) {
                throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
            }

            foreach ($data as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $ip = trim((string) ( $item['server_ip'] ?? '' ));
                $id = (string) ( $item['id'] ?? '' );
                if ($ip === '' || $id === '') {
                    continue;
                }
                $servers[] = [
                    'external_id' => $id,
                    'identifier' => $id,
                    'name' => (string) ( $item['name'] ?? $ip . ':' . (int) ( $item['server_port'] ?? 0 ) ),
                    'ip' => $ip,
                    'port' => (int) ( $item['server_port'] ?? 0 ),
                    'suspended' => !( $item['enabled'] ?? true ) || (bool) ( $item['blocked'] ?? false ),
                    'game' => self::mapGame((string) ( $item['game_id'] ?? '' )),
                ];
            }

            $lastPage = (int) ( $json['last_page'] ?? 1 );
            $page++;
        } while ($page <= $lastPage && $page <= self::MAX_PAGES);

        return $servers;
    }

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int, map: string, hostname: string}
     */
    public function status(string $baseUrl, string $token, string $id): array
    {
        $processActive = false;

        try {
            $statusResp = $this->request($baseUrl, $token, 'GET', '/servers/' . rawurlencode($id) . '/status');
            $statusJson = json_decode((string) $statusResp->getBody(), true);
            $processActive = (bool) ( is_array($statusJson) ? $statusJson['processActive'] ?? false : false );
        } catch (\RuntimeException) {
            // @mago-expect lint:no-empty-catch-clause — an unreachable panel reports the process as stopped.
        }

        $players = 0;
        $maxPlayers = 0;
        $map = '';
        $hostname = '';
        $queryOnline = false;

        try {
            $queryResp = $this->request($baseUrl, $token, 'GET', '/servers/' . rawurlencode($id) . '/query');
            $q = json_decode((string) $queryResp->getBody(), true);
            if (is_array($q)) {
                $queryOnline = strtolower((string) ( $q['status'] ?? '' )) === 'online';
                $hostname = (string) ( $q['hostname'] ?? '' );
                $map = (string) ( $q['map'] ?? '' );
                // `players` is a preformatted "used/max" string in v4.
                if (preg_match('~(\d+)\s*/\s*(\d+)~', (string) ( $q['players'] ?? '' ), $m)) {
                    $players = (int) $m[1];
                    $maxPlayers = (int) $m[2];
                }
            }
        } catch (\RuntimeException) {
            // @mago-expect lint:no-empty-catch-clause — an unreachable panel reports no live facts.
        }

        $online = $processActive || $queryOnline;

        return [
            'online' => $online,
            'state' => $online ? 'running' : 'offline',
            'players' => $players,
            'maxPlayers' => $maxPlayers,
            'map' => $map,
            'hostname' => $hostname,
        ];
    }

    public function power(string $baseUrl, string $token, string $id, string $signal): void
    {
        $action = match ($signal) {
            'start' => 'start',
            'stop' => 'stop',
            'restart', 'kill' => 'restart',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->request($baseUrl, $token, 'POST', '/servers/' . rawurlencode($id) . '/' . $action);
    }

    public function sendCommand(string $baseUrl, string $token, string $id, string $command): void
    {
        $this->request($baseUrl, $token, 'POST', '/servers/' . rawurlencode($id) . '/console', [
            'json' => ['command' => $command],
        ]);
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $baseUrl, string $token, string $id): string
    {
        $response = $this->request($baseUrl, $token, 'GET', '/servers/' . rawurlencode($id) . '/console');
        $json = json_decode((string) $response->getBody(), true);

        return (string) ( is_array($json) ? $json['console'] ?? '' : '' );
    }

    /**
     * GameAP game_id (a game code string, e.g. "cstrike") → Flute mod key.
     * Empty when unknown so the import step falls back to a manual pick.
     */
    public static function mapGame(string $gameId): string
    {
        return match (strtolower(trim($gameId))) {
            'cstrike' => '10',
            'csgo', 'cs2' => '730',
            'css', 'cssource', 'csource' => '240',
            'tf2', 'teamfortress' => '440',
            'l4d2', 'left4dead2' => '550',
            'garrysmod', 'gmod' => '4000',
            'rust' => '252490',
            'minecraft' => 'minecraft',
            'samp' => 'samp',
            default => '',
        };
    }

    /**
     * @param array{query?: array<string, mixed>, json?: array<string, mixed>} $options
     * @throws \RuntimeException with a user-facing translated message
     */
    private function request(
        string $baseUrl,
        string $token,
        string $method,
        string $path,
        array $options = [],
    ): \Psr\Http\Message\ResponseInterface {
        $token = trim($token);

        if ($token === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $base = rtrim(trim($baseUrl), '/');

        if (!preg_match('~^https?://[^\s/]+~i', $base)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_url'));
        }

        $client = PanelHttp::client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ]);

        try {
            $response = $client->request($method, $base . '/api' . $path, $options);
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
