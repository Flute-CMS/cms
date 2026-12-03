<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * Pterodactyl/Pelican server list. ptla_ keys use the application API (every server), ptlc_ keys the client API (accessible servers).
 * Unprefixed keys try application, then client on 401/403. Pelican is wire-compatible.
 */
final class PanelImportService
{
    private const MAX_PAGES = 10;

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function fetchServers(string $baseUrl, string $apiKey): array
    {
        $base = rtrim(trim($baseUrl), '/');

        if (!preg_match('~^https?://[^\s/]+~i', $base)) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_url'));
        }

        $key = trim($apiKey);

        if (str_starts_with($key, 'ptlc_')) {
            return $this->fetchList($base, $key, true);
        }

        if (str_starts_with($key, 'ptla_')) {
            return $this->fetchList($base, $key, false);
        }

        try {
            return $this->fetchList($base, $key, false);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === __('admin-server.import.errors.unauthorized')) {
                return $this->fetchList($base, $key, true);
            }

            throw $e;
        }
    }

    public static function isClientKey(string $apiKey): bool
    {
        return str_starts_with(trim($apiKey), 'ptlc_');
    }

    /**
     * @return list<array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool}>
     */
    private function fetchList(string $base, string $key, bool $clientApi): array
    {
        $client = PanelHttp::client([
            'timeout' => 12,
            'connect_timeout' => 6,
            'http_errors' => false,
            'allow_redirects' => [
                'max' => 3,
                'strict' => true,
                'referer' => false,
                'protocols' => ['http', 'https'],
            ],
            'headers' => [
                'Authorization' => 'Bearer ' . $key,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ]);

        $path = $clientApi ? '/api/client' : '/api/application/servers';

        $servers = [];
        $page = 1;

        do {
            $query = ['per_page' => 100, 'page' => $page];
            if (!$clientApi) {
                $query['include'] = 'allocations';
            }

            try {
                $response = $client->get($base . $path, ['query' => $query]);
            } catch (ConnectException) {
                throw new \RuntimeException(__('admin-server.import.errors.unreachable'));
            } catch (RequestException) {
                throw new \RuntimeException(__('admin-server.import.errors.request_failed'));
            }

            $status = $response->getStatusCode();

            if ($status === 401 || $status === 403) {
                throw new \RuntimeException(__('admin-server.import.errors.unauthorized'));
            }

            if ($status !== 200) {
                throw new \RuntimeException(__('admin-server.import.errors.bad_response', ['%code%' => $status]));
            }

            $json = json_decode((string) $response->getBody(), true);

            if (!is_array($json) || ( $json['object'] ?? '' ) !== 'list' || !is_array($json['data'] ?? null)) {
                throw new \RuntimeException(__('admin-server.import.errors.bad_payload'));
            }

            foreach ($json['data'] as $item) {
                $mapped = $this->mapServer(is_array($item) ? $item : []);
                if ($mapped !== null) {
                    $servers[] = $mapped;
                }
            }

            $totalPages = (int) ( $json['meta']['pagination']['total_pages'] ?? 1 );
            $page++;
        } while ($page <= $totalPages && $page <= self::MAX_PAGES);

        return $servers;
    }

    /**
     * Maps either API shape: application (suspended, allocation id, alias) or client (is_suspended, is_default, ip_alias).
     *
     * @param array<string, mixed> $item
     * @return array{external_id: string, identifier: string, name: string, ip: string, port: int, suspended: bool}|null
     */
    private function mapServer(array $item): ?array
    {
        $attr = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];
        $name = trim((string) ( $attr['name'] ?? '' ));

        if ($name === '') {
            return null;
        }

        $allocations = $attr['relationships']['allocations']['data'] ?? [];
        $defaultId = $attr['allocation'] ?? null;
        $chosen = null;

        foreach (is_array($allocations) ? $allocations : [] as $allocation) {
            $aAttr = is_array($allocation['attributes'] ?? null) ? $allocation['attributes'] : [];
            if ($chosen === null) {
                $chosen = $aAttr;
            }
            if (!empty($aAttr['is_default'])) {
                $chosen = $aAttr;
                break;
            }
            if ($defaultId !== null && (int) ( $aAttr['id'] ?? 0 ) === (int) $defaultId) {
                $chosen = $aAttr;
                break;
            }
        }

        if ($chosen === null || ( $chosen['ip'] ?? '' ) === '') {
            return null;
        }

        $alias = trim((string) ( $chosen['alias'] ?? $chosen['ip_alias'] ?? '' ));

        return [
            'external_id' => (string) ( $attr['id'] ?? $attr['identifier'] ?? '' ),
            'identifier' => (string) ( $attr['identifier'] ?? '' ),
            'name' => $name,
            'ip' => $alias !== '' ? $alias : (string) $chosen['ip'],
            'port' => (int) ( $chosen['port'] ?? 0 ),
            'suspended' => (bool) ( $attr['suspended'] ?? $attr['is_suspended'] ?? false ),
            'game' => self::detectGame($attr),
        ];
    }

    /**
     * Best-effort mod key from the egg fingerprint; empty when unknown (the import step then asks).
     *
     * @param array<string, mixed> $attr
     */
    public static function detectGame(array $attr): string
    {
        $haystack = strtolower(implode(' ', [
            (string) ( $attr['docker_image'] ?? '' ),
            (string) ( $attr['container']['image'] ?? '' ),
            (string) ( $attr['invocation'] ?? '' ),
            (string) ( $attr['name'] ?? '' ),
        ]));

        $map = [
            'cs2' => '730',
            'counter-strike 2' => '730',
            'csgo' => '730',
            'cs:go' => '730',
            'cssv34' => '240',
            'cs:s' => '240',
            'rust' => '252490',
            'minecraft' => 'minecraft',
            'paper' => 'minecraft',
            'purpur' => 'minecraft',
            'spigot' => 'minecraft',
            'bukkit' => 'minecraft',
            'forge' => 'minecraft',
            'fabric' => 'minecraft',
            'garrys' => '4000',
            'gmod' => '4000',
            'team fortress' => '440',
            'tf2' => '440',
            'left 4 dead 2' => '550',
            'l4d2' => '550',
            'unturned' => '304930',
            'scpsl' => 'scpsl',
            'scp:' => 'scpsl',
            'scp ' => 'scpsl',
            '7 days to die' => '251570',
            '7dtd' => '251570',
            'zomboid' => '108600',
            'arma' => '107410',
            'ark' => '346110',
            'fivem' => 'gta5',
            'gta' => 'gta5',
            'samp' => 'samp',
            'xash' => 'xash3d',
        ];

        foreach ($map as $needle => $mod) {
            if (str_contains($haystack, $needle)) {
                return $mod;
            }
        }

        return '';
    }
}
