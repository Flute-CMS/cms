<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * MCSManager v10 API. Auth is the apikey query param; responses are { status, data, time }.
 *
 * Listing depends on the key's user: admins enumerate daemons, regular users only see granted instances.
 *
 * An instance is addressed by daemonId + instanceUuid (both 32-char hex), concatenated into the 64-char panel_identifier.
 */
final class McsManagerClient
{
    // ponytail: one detail call per server, bounded like MAX_PAGES; a lazy per-row fetch if accounts outgrow it.
    private const MAX_DETAILS = 100;

    private const MAX_PAGES = 10;

    private const PAGE_SIZE = 100;

    /** Permission level of a panel administrator (MCSManager `ROLE.ADMIN`). */
    private const ROLE_ADMIN = 10;

    /** MCSManager instance status codes. */
    private const STATUS_BUSY = -1;

    private const STATUS_STOP = 0;

    private const STATUS_STOPPING = 1;

    private const STATUS_STARTING = 2;

    private const STATUS_RUNNING = 3;

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $baseUrl, string $apiKey): array
    {
        $base = $this->base($baseUrl);
        $fallbackIp = (string) parse_url($base, PHP_URL_HOST);
        $me = $this->request($base, $apiKey, 'GET', '/api/auth/');
        $me = is_array($me) ? $me : [];

        return (int) ( $me['permission'] ?? 0 ) >= self::ROLE_ADMIN
            ? $this->listPanelServers($base, $apiKey, $fallbackIp)
            : $this->listOwnServers($base, $apiKey, $me, $fallbackIp);
    }

    /**
     * Every instance of every daemon (admin key).
     *
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    private function listPanelServers(string $base, string $apiKey, string $fallbackIp): array
    {
        $servers = [];

        foreach ($this->daemons($base, $apiKey) as $daemon) {
            $daemonId = (string) ( $daemon['uuid'] ?? '' );

            if ($daemonId === '') {
                continue;
            }

            $daemonIp = $this->publicIp((string) ( $daemon['ip'] ?? '' ), $fallbackIp);
            $page = 1;

            do {
                $data = $this->request($base, $apiKey, 'GET', '/api/service/remote_service_instances', [
                    'daemonId' => $daemonId,
                    'page' => $page,
                    'page_size' => self::PAGE_SIZE,
                ]);

                $rows = is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [];

                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $uuid = (string) ( $row['instanceUuid'] ?? '' );

                    if ($uuid === '') {
                        continue;
                    }

                    $servers[] = $this->row(
                        $daemonId,
                        $uuid,
                        is_array($row['config'] ?? null) ? $row['config'] : [],
                        $daemonIp,
                    );
                }

                $maxPage = (int) ( is_array($data) ? $data['maxPage'] ?? 1 : 1 );
                $page++;
            } while ($page <= $maxPage && $page <= self::MAX_PAGES);
        }

        return $servers;
    }

    /**
     * The account only carries daemon/instance pairs, so each instance is detailed individually.
     *
     * @param array<string, mixed> $me
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    private function listOwnServers(string $base, string $apiKey, array $me, string $fallbackIp): array
    {
        $instances = is_array($me['instances'] ?? null) ? $me['instances'] : [];
        $servers = [];

        foreach (array_slice($instances, 0, self::MAX_DETAILS) as $instance) {
            if (!is_array($instance)) {
                continue;
            }

            $daemonId = (string) ( $instance['daemonId'] ?? '' );
            $uuid = (string) ( $instance['instanceUuid'] ?? '' );

            if ($daemonId === '' || $uuid === '') {
                continue;
            }

            $detail = $this->request($base, $apiKey, 'GET', '/api/instance', [
                'daemonId' => $daemonId,
                'uuid' => $uuid,
            ]);

            $config = is_array($detail) && is_array($detail['config'] ?? null) ? $detail['config'] : [];
            $servers[] = $this->row($daemonId, $uuid, $config, $fallbackIp);
        }

        return $servers;
    }

    /**
     * @param array<array-key, mixed> $config
     * @return array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}
     */
    private function row(string $daemonId, string $uuid, array $config, string $daemonIp): array
    {
        $identifier = self::identifier($daemonId, $uuid);
        [$ip, $port] = $this->address($config, $daemonIp);

        return [
            'external_id' => $identifier,
            'identifier' => $identifier,
            'name' => (string) ( $config['nickname'] ?? $uuid ),
            'ip' => $ip,
            'port' => $port,
            'suspended' => false,
            'game' => self::mapGame(
                (string) ( $config['type'] ?? '' ) . ' ' . (string) ( $config['startCommand'] ?? '' ),
            ),
        ];
    }

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int, version: string, cpu: float, memory: int, disk: int}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $baseUrl, string $apiKey, string $identifier): array
    {
        $data = $this->request($baseUrl, $apiKey, 'GET', '/api/instance', self::split($identifier));
        $data = is_array($data) ? $data : [];
        $info = is_array($data['info'] ?? null) ? $data['info'] : [];
        $process = is_array($data['processInfo'] ?? null) ? $data['processInfo'] : [];
        $code = (int) ( $data['status'] ?? self::STATUS_STOP );

        return [
            'online' => $code === self::STATUS_RUNNING,
            'state' => match ($code) {
                self::STATUS_RUNNING => 'running',
                self::STATUS_STARTING => 'starting',
                self::STATUS_STOPPING, self::STATUS_BUSY => 'stopping',
                default => 'offline',
            },
            'players' => max(0, (int) ( $info['currentPlayers'] ?? -1 )),
            'maxPlayers' => max(0, (int) ( $info['maxPlayers'] ?? -1 )),
            'version' => (string) ( $info['version'] ?? '' ),
            'cpu' => (float) ( $process['cpu'] ?? 0 ),
            'memory' => (int) ( $process['memory'] ?? 0 ),
            'disk' => (int) ( $data['space'] ?? 0 ) ?: (int) ( $info['storageUsage'] ?? 0 ),
        ];
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function power(string $baseUrl, string $apiKey, string $identifier, string $signal): void
    {
        $action = match ($signal) {
            'start' => 'open',
            'stop' => 'stop',
            'restart' => 'restart',
            'kill' => 'kill',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->request($baseUrl, $apiKey, 'GET', '/api/protected_instance/' . $action, self::split($identifier));
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function sendCommand(string $baseUrl, string $apiKey, string $identifier, string $command): void
    {
        $this->request(
            $baseUrl,
            $apiKey,
            'GET',
            '/api/protected_instance/command',
            self::split($identifier) + ['command' => $command],
        );
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $baseUrl, string $apiKey, string $identifier): string
    {
        $data = $this->request(
            $baseUrl,
            $apiKey,
            'GET',
            '/api/protected_instance/outputlog',
            self::split($identifier) + ['size' => '100KB'],
        );

        return is_string($data) ? $data : '';
    }

    /** Packs the daemon + instance pair into one `panel_identifier` value. */
    public static function identifier(string $daemonId, string $instanceUuid): string
    {
        $daemonId = trim($daemonId);
        $instanceUuid = trim($instanceUuid);

        return preg_match('~^[0-9a-f]{32}$~i', $daemonId) === 1
            ? strtolower($daemonId . $instanceUuid)
            : $daemonId . ':' . $instanceUuid;
    }

    /**
     * @return array{daemonId: string, uuid: string}
     * @throws \RuntimeException when the stored identifier is not a pair
     */
    public static function split(string $identifier): array
    {
        $identifier = trim($identifier);

        if (preg_match('~^([0-9a-f]{32})([0-9a-f]{32})$~i', $identifier, $m) === 1) {
            return ['daemonId' => $m[1], 'uuid' => $m[2]];
        }

        if (substr_count($identifier, ':') === 1) {
            [$daemonId, $uuid] = explode(':', $identifier);

            if ($daemonId !== '' && $uuid !== '') {
                return ['daemonId' => $daemonId, 'uuid' => $uuid];
            }
        }

        throw new \RuntimeException(__('admin-server.panel.errors.server_not_found'));
    }

    public static function mapGame(string $hint): string
    {
        $hint = strtolower($hint);

        return match (true) {
            str_contains($hint, 'minecraft'), str_contains($hint, 'server.jar') => 'minecraft',
            str_contains($hint, 'cs2'), str_contains($hint, 'csgo') => '730',
            str_contains($hint, 'rust') => '252490',
            str_contains($hint, 'garrys'), str_contains($hint, 'gmod'), str_contains($hint, 'srcds') => '4000',
            str_contains($hint, 'terraria') => 'terraria',
            default => '',
        };
    }

    /**
     * @return list<array<string, mixed>>
     * @throws \RuntimeException with a user-facing translated message
     */
    private function daemons(string $base, string $apiKey): array
    {
        $data = $this->request($base, $apiKey, 'GET', '/api/service/remote_services_list');

        if (!is_array($data)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
        }

        return array_values(array_filter($data, 'is_array'));
    }

    /**
     * Address fallback: ping config, then first docker port mapping, then base port; IP falls back to the daemon host.
     *
     * @param array<array-key, mixed> $config
     * @return array{0: string, 1: int}
     */
    private function address(array $config, string $daemonIp): array
    {
        $ping = is_array($config['pingConfig'] ?? null) ? $config['pingConfig'] : [];
        $ip = $this->publicIp((string) ( $ping['ip'] ?? '' ), $daemonIp);
        $port = (int) ( $ping['port'] ?? 0 );

        if ($port > 0) {
            return [$ip, $port];
        }

        $docker = is_array($config['docker'] ?? null) ? $config['docker'] : [];
        $ports = is_array($docker['ports'] ?? null) ? $docker['ports'] : [];

        foreach ($ports as $mapping) {
            // "25565:25565/tcp" — the host port is the first segment.
            $host = (int) strtok((string) $mapping, ':');

            if ($host > 0) {
                return [$ip, $host];
            }
        }

        return [$ip, (int) ( $config['basePort'] ?? 0 )];
    }

    private function publicIp(string $ip, string $fallback): string
    {
        $ip = trim($ip);

        return $ip === '' || $ip === '0.0.0.0' || $ip === 'localhost' || str_starts_with($ip, '127.') ? $fallback : $ip;
    }

    /**
     * @param array<string, mixed> $query
     * @return mixed the `data` field of the envelope
     * @throws \RuntimeException with a user-facing translated message
     */
    private function request(string $baseUrl, string $apiKey, string $method, string $path, array $query = [])
    {
        $apiKey = trim($apiKey);

        if ($apiKey === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $client = PanelHttp::client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/json',
                'x-request-api-key' => $apiKey,
                'x-requested-with' => 'XMLHttpRequest',
            ],
        ]);

        try {
            $response = $client->request($method, $this->base($baseUrl) . $path, [
                'query' => $query + ['apikey' => $apiKey],
            ]);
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

        if (!is_array($json) || !array_key_exists('data', $json)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
        }

        // The panel answers 200 with the real code inside the envelope.
        $code = (int) ( $json['status'] ?? 200 );

        if ($code === 401 || $code === 403) {
            throw new \RuntimeException(__('admin-server.panel.errors.unauthorized_client'));
        }

        if ($code >= 400) {
            throw new \RuntimeException(
                is_string($json['data']) && $json['data'] !== ''
                    ? $json['data']
                    : __('admin-server.import.errors.bad_response', ['%code%' => $code]),
            );
        }

        return $json['data'];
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
