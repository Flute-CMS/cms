<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Admin\Packages\Server\Support\PanelErrors;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * CSHOST API v2: one token addresses exactly one game server, so a connection maps 1:1 to a server.
 *
 * Wire format: GET https://cshost.com.ua/api2&token=…&query=… (the documented form, no `?`); success when `status` is "OK" in any case.
 */
final class CshostClient
{
    public const BASE_URL = 'https://cshost.com.ua';

    private const ENDPOINT = '/api2';

    public function __construct(
        private readonly ?Client $http = null,
    ) {
    }

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int, map: string, hostname: string, game: string, ip: string, port: int, server_id: int}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $token): array
    {
        $json = $this->request($token, 'status');

        $data = is_array($json['data'] ?? null) ? $json['data'] : [];
        $s = is_array($data['s'] ?? null) ? $data['s'] : [];
        $b = is_array($data['b'] ?? null) ? $data['b'] : [];
        $online = (int) ( $json['online'] ?? 0 ) === 1;

        [$ip, $port] = self::splitAddress((string) ( $json['server_address'] ?? '' ));

        return [
            'online' => $online,
            'state' => $online ? 'running' : 'offline',
            'players' => (int) ( $s['players'] ?? 0 ),
            'maxPlayers' => (int) ( $s['playersmax'] ?? $json['server_maxslots'] ?? 0 ),
            'map' => (string) ( $s['map'] ?? '' ),
            'hostname' => trim((string) ( $s['name'] ?? '' )),
            'game' => MyArenaClient::mapGame((string) ( $s['game'] ?? '' ), (string) ( $b['type'] ?? '' )),
            'ip' => $ip,
            'port' => $port,
            'server_id' => (int) ( $json['server_id'] ?? 0 ),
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

        $address = $status['ip'] . ':' . $status['port'];
        $id = $status['server_id'] !== 0 ? (string) $status['server_id'] : $address;

        return [[
            'external_id' => $id,
            'identifier' => $id,
            'name' => $status['hostname'] !== '' ? $status['hostname'] : $address,
            'ip' => $status['ip'],
            'port' => $status['port'],
            'suspended' => false,
            'game' => $status['game'],
        ]];
    }

    /**
     * The API has start and stop only: a blind stop-then-start could leave the server down, since stop returns before the server is off.
     */
    public function power(string $token, string $signal): void
    {
        $query = match ($signal) {
            'start' => 'start',
            'stop', 'kill' => 'stop',
            'restart' => throw new \RuntimeException(__('admin-server.panel.errors.restart_unsupported')),
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->request($token, $query);
    }

    public function sendCommand(string $token, string $command): void
    {
        $this->request($token, 'consolecmd', ['cmd' => $command]);
    }

    /** @return array{0: string, 1: int} */
    private static function splitAddress(string $address): array
    {
        $address = trim($address);
        $colon = strrpos($address, ':');

        if ($colon === false) {
            return [$address, 0];
        }

        return [substr($address, 0, $colon), (int) substr($address, $colon + 1)];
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

        $client = $this->http ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);

        $params = http_build_query(['token' => $token, 'query' => $query] + $extra, '', '&', PHP_QUERY_RFC3986);

        try {
            $response = $client->get(self::BASE_URL . self::ENDPOINT . '&' . $params, ['http_errors' => false]);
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
