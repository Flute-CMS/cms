<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Admin\Packages\Server\Support\PanelErrors;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * Multicraft API, checked against the official MulticraftAPI.php.
 * POST {panel}/api.php with _MulticraftAPIMethod, _MulticraftAPIUser, _MulticraftAPIKey plus the call's params;
 * the key is md5(apiKey . param VALUES in order . method . user): plain md5, not HMAC, no sorting.
 *
 * Response: { success: bool, errors: string[], data: array }.
 *
 * Multicraft is Minecraft-only, so imported servers use the "minecraft" mod.
 * Response field names are docs-derived, so reads accept key variants.
 */
final class MulticraftClient
{
    // ponytail: one detail call per server, bounded like MAX_PAGES; a lazy per-row fetch if accounts outgrow it.
    private const MAX_DETAILS = 100;

    /**
     * @param array<string, scalar> $params
     * @return array<string, mixed>|list<mixed>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function call(string $baseUrl, string $user, string $key, string $method, array $params = []): array
    {
        $user = trim($user);
        $key = trim($key);

        if ($user === '' || $key === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $base = rtrim(trim($baseUrl), '/');

        if (!preg_match('~^https?://[^\s/]+~i', $base)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_url'));
        }

        $signBase = '';
        foreach ($params as $value) {
            $signBase .= (string) $value;
        }
        $signBase .= $method . $user;

        $fields = $params;
        $fields['_MulticraftAPIMethod'] = $method;
        $fields['_MulticraftAPIUser'] = $user;
        $fields['_MulticraftAPIKey'] = md5($key . $signBase);

        $client = PanelHttp::client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);

        try {
            $response = $client->post($base . '/api.php', ['form_params' => $fields]);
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

        $json = json_decode((string) $response->getBody(), true);

        if (!is_array($json)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
        }

        if (empty($json['success'])) {
            $errors = is_array($json['errors'] ?? null) ? $json['errors'] : [];

            throw new \RuntimeException(PanelErrors::message((string) ( $errors[0] ?? '' )));
        }

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool, game: string}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function listServers(string $baseUrl, string $user, string $key): array
    {
        $data = $this->call($baseUrl, $user, $key, 'listServers');

        $servers = [];

        foreach (array_slice($data, 0, self::MAX_DETAILS, true) as $rowKey => $value) {
            // The list may be id => name, or a list of {id,name} rows.
            if (is_array($value)) {
                $id = (string) ( $value['id'] ?? $rowKey );
                $name = (string) ( $value['name'] ?? $id );
            } elseif (ctype_digit((string) $rowKey)) {
                $id = (string) $rowKey;
                $name = (string) $value;
            } else {
                $id = (string) $value;
                $name = (string) $rowKey;
            }

            if ($id === '' || !ctype_digit($id)) {
                continue;
            }

            $detail = [];
            try {
                $detail = $this->call($baseUrl, $user, $key, 'getServer', ['id' => $id]);
            } catch (\RuntimeException) {
                // @mago-expect lint:no-empty-catch-clause Detail call may be denied for limited API keys — the empty-ip row is skipped below.
            }

            $ip = trim((string) ( $detail['ip'] ?? $detail['host'] ?? '' ));

            if ($ip === '') {
                continue;
            }

            $servers[] = [
                'external_id' => $id,
                'identifier' => $id,
                'name' => trim((string) ( $detail['name'] ?? $name )) !== ''
                    ? (string) ( $detail['name'] ?? $name )
                    : $id,
                'ip' => $ip,
                'port' => (int) ( $detail['port'] ?? 25565 ),
                'suspended' => false,
                'game' => 'minecraft',
            ];
        }

        return $servers;
    }

    /**
     * @return array{online: bool, state: string, players: int, maxPlayers: int}
     * @throws \RuntimeException with a user-facing translated message
     */
    public function status(string $baseUrl, string $user, string $key, string $id): array
    {
        $data = $this->call($baseUrl, $user, $key, 'getServerStatus', ['id' => $id, 'player_list' => 0]);

        $raw = strtolower((string) ( $data['status'] ?? '' ));
        $online = in_array($raw, ['1', 'online', 'running', 'started'], true) || ( $data['status'] ?? null ) === 1;

        return [
            'online' => $online,
            'state' => $online ? 'running' : 'offline',
            'players' => (int) ( $data['onlinePlayers'] ?? $data['players'] ?? 0 ),
            'maxPlayers' => (int) ( $data['maxPlayers'] ?? 0 ),
        ];
    }

    public function power(string $baseUrl, string $user, string $key, string $id, string $signal): void
    {
        $method = match ($signal) {
            'start' => 'startServer',
            'stop' => 'stopServer',
            'restart', 'kill' => 'restartServer',
            default => throw new \RuntimeException(__('admin-server.panel.errors.bad_signal')),
        };

        $this->call($baseUrl, $user, $key, $method, ['id' => $id]);
    }

    public function sendCommand(string $baseUrl, string $user, string $key, string $id, string $command): void
    {
        $this->call($baseUrl, $user, $key, 'sendConsoleCommand', ['server_id' => $id, 'command' => $command]);
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function console(string $baseUrl, string $user, string $key, string $id): string
    {
        $data = $this->call($baseUrl, $user, $key, 'getServerLog', ['id' => $id]);

        if (isset($data['log'])) {
            return (string) $data['log'];
        }

        if (isset($data['content'])) {
            return (string) $data['content'];
        }

        return is_string($data[0] ?? null) ? implode("\n", array_map('strval', $data)) : '';
    }
}
