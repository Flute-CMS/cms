<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * CubeCoders AMP API, checked against the official ampapi-node SDK.
 * Every call is POST {amp}/API/{Module}/{Method} with SESSIONID (uppercase) in the JSON body; the session
 * comes from Core/Login {username, password, token: "", rememberMe: false}.
 * Per-instance calls proxy through POST {amp}/API/ADSModule/Servers/{InstanceID}/API/Core/{Method}.
 *
 * Sessions are cached and re-issued on an unauthorized reply. AMP's run state
 * is an integer enum (20 = Ready/Running).
 */
final class AmpClient
{
    private const STATE_RUNNING = 20;

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $baseUrl, string $user, string $pass): array
    {
        $targets = $this->call($baseUrl, $user, $pass, 'ADSModule/GetInstances');
        $targets = is_array($targets) ? $targets : [];

        $servers = [];

        foreach ($targets as $target) {
            $instances = is_array($target['AvailableInstances'] ?? null) ? $target['AvailableInstances'] : [];

            foreach ($instances as $instance) {
                if (!is_array($instance) || (string) ( $instance['Module'] ?? '' ) === 'ADS') {
                    continue;
                }

                $id = (string) ( $instance['InstanceID'] ?? '' );
                if ($id === '') {
                    continue;
                }

                [$ip, $port] = $this->endpoint($instance);

                $servers[] = [
                    'external_id' => $id,
                    'identifier' => $id,
                    'name' => (string) ( $instance['FriendlyName'] ?? $instance['InstanceName'] ?? $id ),
                    'ip' => $ip,
                    'port' => $port,
                    'suspended' => (bool) ( $instance['Suspended'] ?? false ),
                    'game' => (string) ( $instance['Module'] ?? '' ) === 'Minecraft' ? 'minecraft' : '',
                ];
            }
        }

        return $servers;
    }

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $baseUrl, string $user, string $pass, string $instanceId): array
    {
        $status = $this->core($baseUrl, $user, $pass, $instanceId, 'GetStatus');
        $status = is_array($status) ? $status : [];

        $state = (int) ( $status['State'] ?? -1 );
        $players = is_array($status['Metrics']['Active Users'] ?? null) ? $status['Metrics']['Active Users'] : [];

        return [
            'online' => $state === self::STATE_RUNNING,
            'state' => match (true) {
                $state === self::STATE_RUNNING => 'running',
                in_array($state, [5, 7, 10, 30, 70, 75, 80], true) => 'starting',
                default => 'offline',
            },
            'players' => (int) ( $players['RawValue'] ?? 0 ),
            'maxPlayers' => (int) ( $players['MaxValue'] ?? 0 ),
        ];
    }

    public function power(string $baseUrl, string $user, string $pass, string $instanceId, string $signal): void
    {
        $method = match ($signal) {
            'start' => 'Start',
            'stop' => 'Stop',
            'restart' => 'Restart',
            'kill' => 'Kill',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->core($baseUrl, $user, $pass, $instanceId, $method);
    }

    public function sendCommand(string $baseUrl, string $user, string $pass, string $instanceId, string $command): void
    {
        $this->core($baseUrl, $user, $pass, $instanceId, 'SendConsoleMessage', ['message' => $command]);
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $baseUrl, string $user, string $pass, string $instanceId): string
    {
        $updates = $this->core($baseUrl, $user, $pass, $instanceId, 'GetUpdates');
        $entries = is_array($updates['ConsoleEntries'] ?? null) ? $updates['ConsoleEntries'] : [];

        $lines = [];
        foreach ($entries as $entry) {
            if (is_array($entry) && isset($entry['Contents'])) {
                $lines[] = (string) $entry['Contents'];
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $params
     * @throws \RuntimeException with a user-facing translated message
     */
    private function core(
        string $baseUrl,
        string $user,
        string $pass,
        string $instanceId,
        string $method,
        array $params = [],
    ): mixed {
        return $this->call(
            $baseUrl,
            $user,
            $pass,
            'ADSModule/Servers/' . rawurlencode($instanceId) . '/API/Core/' . $method,
            $params,
        );
    }

    /**
     * @param array<string, mixed> $params
     * @throws \RuntimeException with a user-facing translated message
     */
    private function call(string $baseUrl, string $user, string $pass, string $path, array $params = []): mixed
    {
        $session = $this->session($baseUrl, $user, $pass, false);
        $body = $this->post($baseUrl, $path, $params + ['SESSIONID' => $session]);

        if ($this->isAuthFailure($body)) {
            $session = $this->session($baseUrl, $user, $pass, true);
            $body = $this->post($baseUrl, $path, $params + ['SESSIONID' => $session]);
        }

        return $body;
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    private function session(string $baseUrl, string $user, string $pass, bool $fresh): string
    {
        $user = trim($user);
        $pass = trim($pass);

        if ($user === '' || $pass === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $cacheKey = 'amp.session.' . md5($this->base($baseUrl) . '|' . $user);

        if (!$fresh) {
            $cached = cache()->get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $body = $this->post($this->base($baseUrl), 'Core/Login', [
            'username' => $user,
            'password' => $pass,
            'token' => '',
            'rememberMe' => false,
            'SESSIONID' => '',
        ]);

        $sessionId = is_array($body) ? (string) ( $body['sessionID'] ?? '' ) : '';

        if ($sessionId === '' || is_array($body) && ( $body['success'] ?? true ) === false) {
            throw new \RuntimeException(__('admin-server.import.errors.invalid_credentials'));
        }

        cache()->set($cacheKey, $sessionId, 600);

        return $sessionId;
    }

    /**
     * @param array<string, mixed> $data
     * @throws \RuntimeException with a user-facing translated message
     */
    private function post(string $baseUrl, string $path, array $data): mixed
    {
        $client = PanelHttp::client([
            'timeout' => 15,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/vnd.cubecoders-ampapi',
                'Content-Type' => 'application/json',
            ],
        ]);

        try {
            $response = $client->post($this->base($baseUrl) . '/API/' . $path, ['json' => $data]);
        } catch (ConnectException) {
            throw new \RuntimeException(__('admin-server.import.errors.unreachable'));
        } catch (RequestException) {
            throw new \RuntimeException(__('admin-server.import.errors.request_failed'));
        }

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_response', [
                '%code%' => $response->getStatusCode(),
            ]));
        }

        return json_decode((string) $response->getBody(), true);
    }

    private function isAuthFailure(mixed $body): bool
    {
        return is_array($body) && isset($body['Title']) && stripos((string) $body['Title'], 'unauthor') !== false;
    }

    /**
     * @param array<string, mixed> $instance
     * @return array{0: string, 1: int}
     */
    private function endpoint(array $instance): array
    {
        $endpoints = is_array($instance['ApplicationEndpoints'] ?? null) ? $instance['ApplicationEndpoints'] : [];
        $raw = '';
        foreach ($endpoints as $endpoint) {
            if (is_array($endpoint) && (string) ( $endpoint['Endpoint'] ?? '' ) !== '') {
                $raw = (string) $endpoint['Endpoint'];

                break;
            }
        }

        $ip = '';
        $port = 0;
        if ($raw !== '' && ( $pos = strrpos($raw, ':') ) !== false) {
            $ip = substr($raw, 0, $pos);
            $port = (int) substr($raw, $pos + 1);
        }

        if ($ip === '' || $ip === '0.0.0.0') {
            $ip = (string) ( $instance['IP'] ?? $ip );
        }

        return [$ip, $port];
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
