<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Core\Database\Entities\PanelConnection;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

final class PanelFileService
{
    private const MAX_FILE_BYTES = 262144;

    /**
     * @return list<array{name: string, is_file: bool, size: int}>
     * @throws \RuntimeException with a user-facing translated message
     */
    public function list(PanelConnection $connection, string $identifier, string $directory): array
    {
        $response = $this->request(
            $connection,
            '/api/client/servers/' . rawurlencode($identifier) . '/files/list?directory=' . rawurlencode($directory),
        );

        $json = json_decode((string) $response->getBody(), true);
        $items = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];

        $out = [];
        foreach ($items as $item) {
            $attr = is_array($item) ? $item['attributes'] ?? [] : [];
            if (!is_array($attr) || !isset($attr['name'])) {
                continue;
            }
            $out[] = [
                'name' => (string) $attr['name'],
                'is_file' => (bool) ( $attr['is_file'] ?? true ),
                'size' => (int) ( $attr['size'] ?? 0 ),
            ];
        }

        return $out;
    }

    /**
     * @throws \RuntimeException with a user-facing translated message
     */
    public function contents(PanelConnection $connection, string $identifier, string $file): string
    {
        $response = $this->request(
            $connection,
            '/api/client/servers/' . rawurlencode($identifier) . '/files/contents?file=' . rawurlencode($file),
        );

        return (string) substr((string) $response->getBody(), 0, self::MAX_FILE_BYTES);
    }

    private function request(PanelConnection $connection, string $path): \Psr\Http\Message\ResponseInterface
    {
        $key = trim((string) $connection->client_key);

        if ($key === '') {
            throw new \RuntimeException(__('admin-server.panel.errors.no_client_key'));
        }

        $client = PanelHttp::client([
            'timeout' => 10,
            'connect_timeout' => 5,
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $key,
                'Accept' => 'application/json',
            ],
        ]);

        try {
            $response = $client->request('GET', $connection->baseUrl() . $path);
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
            throw new \RuntimeException(__('admin-server.scan.errors.path_not_found'));
        }

        if ($status >= 400) {
            throw new \RuntimeException(__('admin-server.import.errors.bad_response', ['%code%' => $status]));
        }

        return $response;
    }
}
