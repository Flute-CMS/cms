<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Admin\Packages\Server\Support\PanelErrors;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * MyArena: one token addresses exactly one game server, so a connection maps 1:1 to a server.
 *
 * Wire format: GET https://www.myarena.ru/api.php?token=…&query=…; success when `status` equals "OK".
 */
final class MyArenaClient
{
    public const BASE_URL = 'https://www.myarena.ru';

    private const ENDPOINT = '/api.php';

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int, map: string, hostname: string, game: string, engine: string, ip: string, port: int, server_id: int, name: string}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $token): array
    {
        $json = $this->request($token, 'status');

        $online = (int) ( $json['online'] ?? 0 );
        $data = is_array($json['data'] ?? null) ? $json['data'] : [];
        $s = is_array($data['s'] ?? null) ? $data['s'] : [];
        $b = is_array($data['b'] ?? null) ? $data['b'] : [];

        $hostname = trim((string) ( $s['name'] ?? '' ));

        return [
            'online' => in_array($online, [1, 2], true),
            'state' => match ($online) {
                1 => 'running',
                2 => 'starting',
                default => 'offline',
            },
            'players' => (int) ( $s['players'] ?? 0 ),
            'maxPlayers' => (int) ( $s['playersmax'] ?? $json['server_maxslots'] ?? 0 ),
            'map' => (string) ( $s['map'] ?? '' ),
            'hostname' => $hostname,
            'game' => self::mapGame((string) ( $s['game'] ?? '' ), (string) ( $b['type'] ?? '' )),
            'engine' => (string) ( $b['type'] ?? '' ),
            'ip' => (string) ( $b['ip'] ?? '' ),
            'port' => (int) ( $b['c_port'] ?? 0 ),
            'server_id' => (int) ( $json['server_id'] ?? 0 ),
            'name' => $hostname,
        ];
    }

    /**
     * Shaped like panel import rows so the shared import wizard consumes it unchanged.
     *
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $token): array
    {
        $status = $this->status($token);

        if ($status['ip'] === '' || $status['port'] === 0) {
            throw new \RuntimeException(__('admin-server.import.errors.no_servers'));
        }

        $id = (string) ( $status['server_id'] !== 0 ? $status['server_id'] : $status['ip'] . ':' . $status['port'] );

        return [[
            'external_id' => $id,
            'identifier' => $id,
            'name' => $status['name'] !== '' ? $status['name'] : $status['ip'] . ':' . $status['port'],
            'ip' => $status['ip'],
            'port' => $status['port'],
            'suspended' => false,
            'game' => $status['game'],
        ]];
    }

    public function power(string $token, string $signal): void
    {
        $query = match ($signal) {
            'start' => 'start',
            'stop' => 'stop',
            'restart', 'kill' => 'restart',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->request($token, $query);
    }

    public function sendCommand(string $token, string $command): void
    {
        $this->request($token, 'consolecmd', ['cmd' => $command]);
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $token): string
    {
        $json = $this->request($token, 'getconsole');

        return (string) ( $json['console_log'] ?? '' );
    }

    /**
     * Game code + engine to Flute mod key; empty when unknown so the import step asks.
     */
    public static function mapGame(string $game, string $engine): string
    {
        $game = strtolower(trim($game));
        $engine = strtolower(trim($engine));

        return match (true) {
            $game === 'csgo', $game === 'cs2' => '730',
            $game === 'css', $game === 'cstrike' && $engine === 'source' => '240',
            $game === 'cstrike' => '10',
            $game === 'tf', $game === 'tf2' => '440',
            $game === 'l4d2', $game === 'left4dead2' => '550',
            $game === 'garrysmod', $game === 'gmod' => '4000',
            default => '',
        };
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, mixed>
     * @throws \RuntimeException with a user-facing translated message
     */
    private function request(string $token, string $query, array $extra = []): array
    {
        $token = trim($token);

        if ($token === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $client = new Client([
            'timeout' => 10,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);

        try {
            $response = $client->get(self::BASE_URL . self::ENDPOINT, [
                'query' => array_merge(['token' => $token, 'query' => $query], $extra),
            ]);
        } catch (ConnectException) {
            throw new \RuntimeException(__('admin-server.import.errors.unreachable'));
        } catch (RequestException) {
            throw new \RuntimeException(__('admin-server.import.errors.request_failed'));
        }

        $status = $response->getStatusCode();

        if ($status >= 400) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_response', ['%code%' => $status]));
        }

        $json = json_decode((string) $response->getBody(), true);

        if (!is_array($json)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
        }

        if (strtoupper((string) ( $json['status'] ?? '' )) !== 'OK') {
            throw new \RuntimeException(PanelErrors::message((string) ( $json['message'] ?? '' )));
        }

        return $json;
    }
}
