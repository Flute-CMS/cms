<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * Nitrado NitrAPI. Docs: https://doc.nitrado.net
 * Bearer long-life token; responses are { status: "success", data: {…} }.
 * Servers are the account's "gameserver" services; details at GET /services/{id}/gameservers → data.gameserver.
 *
 * No REST console-log endpoint (websocket only), so there is no polled console.
 */
final class NitradoClient
{
    // ponytail: one detail call per server, bounded like MAX_PAGES; a lazy per-row fetch if accounts outgrow it.
    private const MAX_DETAILS = 100;

    public const BASE_URL = 'https://api.nitrado.net';

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $token): array
    {
        $data = $this->request($token, 'GET', '/services');
        $services = is_array($data['services'] ?? null) ? $data['services'] : [];

        $servers = [];

        foreach (array_slice($services, 0, self::MAX_DETAILS) as $service) {
            if (!is_array($service) || (string) ( $service['type'] ?? '' ) !== 'gameserver') {
                continue;
            }

            $id = (string) ( $service['id'] ?? '' );
            if ($id === '') {
                continue;
            }

            try {
                $facts = $this->gameserver($token, $id);
            } catch (\RuntimeException) {
                continue;
            }

            if ($facts['ip'] === '') {
                continue;
            }

            $servers[] = [
                'external_id' => $id,
                'identifier' => $id,
                'name' => $facts['hostname'] !== '' ? $facts['hostname'] : $facts['ip'] . ':' . $facts['port'],
                'ip' => $facts['ip'],
                'port' => $facts['port'],
                'suspended' => (string) ( $service['status'] ?? '' ) === 'suspended',
                'game' => self::mapGame($facts['game']),
            ];
        }

        return $servers;
    }

    /**
     * Normalised gameserver snapshot.
     *
     * @return array{online: bool, state: string, players: int, maxPlayers: int, map: string, hostname: string, ip: string, port: int, game: string}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function gameserver(string $token, string $serviceId): array
    {
        $data = $this->request($token, 'GET', '/services/' . rawurlencode($serviceId) . '/gameservers');
        $gs = is_array($data['gameserver'] ?? null) ? $data['gameserver'] : [];
        $query = is_array($gs['query'] ?? null) ? $gs['query'] : [];

        $state = (string) ( $gs['status'] ?? '' );

        return [
            'online' => $state === 'started',
            'state' => match ($state) {
                'started' => 'running',
                'restarting', 'starting', 'installing' => 'starting',
                default => 'offline',
            },
            'players' => (int) ( $query['player_current'] ?? 0 ),
            'maxPlayers' => (int) ( $query['player_max'] ?? $gs['slots'] ?? 0 ),
            'map' => (string) ( $query['map'] ?? '' ),
            'hostname' => (string) ( $query['server_name'] ?? $gs['label'] ?? '' ),
            'ip' => (string) ( $gs['ip'] ?? '' ),
            'port' => (int) ( $gs['port'] ?? 0 ),
            'game' => (string) ( $gs['game'] ?? '' ),
        ];
    }

    public function power(string $token, string $serviceId, string $signal): void
    {
        switch ($signal) {
            case 'stop':
                $this->request($token, 'POST', '/services/' . rawurlencode($serviceId) . '/gameservers/stop');

                return;
            case 'restart':
            case 'kill':
                $this->request($token, 'POST', '/services/' . rawurlencode($serviceId) . '/gameservers/restart');

                return;
            case 'start':
                // Nitrado has no generic /start — you (re)start the installed game.
                $game = $this->gameserver($token, $serviceId)['game'];
                $this->request($token, 'POST', '/services/' . rawurlencode($serviceId) . '/gameservers/games/start', [
                    'form_params' => ['game' => $game],
                ]);

                return;
            default:
                throw new \RuntimeException(__('admin-server.panel.errors.bad_signal'));
        }
    }

    public function sendCommand(string $token, string $serviceId, string $command): void
    {
        $this->request($token, 'POST', '/services/' . rawurlencode($serviceId) . '/gameservers/command', [
            'form_params' => ['command' => $command],
        ]);
    }

    /**
     * Nitrado game short code → Flute mod key. Empty when unknown.
     */
    public static function mapGame(string $game): string
    {
        return match (strtolower(trim($game))) {
            'mc', 'mcbe', 'minecraft', 'mcpe' => 'minecraft',
            'csgo', 'cs2' => '730',
            'rust' => '252490',
            'gmod', 'garrysmod' => '4000',
            'tf2' => '440',
            'l4d2' => '550',
            'arma3' => '107410',
            'ark', 'arksa' => '346110',
            '7dtd' => '251570',
            'samp' => 'samp',
            default => '',
        };
    }

    /**
     * @param array{form_params?: array<string, mixed>} $options
     * @return array<string, mixed>
     * @throws \RuntimeException with a user-facing translated message
     */
    private function request(string $token, string $method, string $path, array $options = []): array
    {
        $token = trim($token);

        if ($token === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $client = new Client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ],
        ]);

        try {
            $response = $client->request($method, self::BASE_URL . $path, $options);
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

        $json = json_decode((string) $response->getBody(), true);

        if (!is_array($json) || ( $json['status'] ?? '' ) !== 'success') {
            throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
        }

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }
}
