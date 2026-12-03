<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Client;

use Closure;
use Flute\Core\Platform\Exceptions\PackagePreparingException;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Update\Package\PackageRuntime;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class PlatformClient
{
    private const ATTEMPTS = 3;

    private const BACKOFF_MS = 200;

    private const CATALOG_PAGES = 10;

    private Client $client;
    private ?Client $files;
    private string $baseUrl;

    /** @var Closure(int): void sleeps the given milliseconds */
    private Closure $sleep;

    public function __construct(?Client $client = null, ?Closure $sleep = null, ?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('platform.api_base_url', 'https://api.flute-cms.com'), '/');
        $this->files = $client;
        $this->client = $client ?? OutboundHttp::client('platform', ['http_errors' => false]);
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /** Plain http is accepted for loopback hosts only, so a dev stand can run without TLS. */
    public static function isSecureUrl(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ( $parts['scheme'] ?? '' ));
        $host = trim(strtolower((string) ( $parts['host'] ?? '' )), '[]');

        return $scheme === 'https' || $scheme === 'http' && in_array($host, ['127.0.0.1', '::1', 'localhost'], true);
    }

    public function connect(
        string $code,
        string $verifier,
        string $installUuid,
        string $redirectUri,
        string $cmsVersion,
        string $phpVersion,
    ): array {
        return $this->request('POST', '/v2/installations/connect', [
            'json' => [
                'code' => $code,
                'code_verifier' => $verifier,
                'install_uuid' => $installUuid,
                'redirect_uri' => $redirectUri,
                'cms_version' => $cmsVersion,
                'php_version' => $phpVersion,
            ],
            'headers' => $this->idempotentHeaders(),
        ]);
    }

    public function activate(
        string $licenseKey,
        string $installUuid,
        string $domain,
        string $cmsVersion,
        string $phpVersion,
        string $domainProof = '',
    ): array {
        return $this->request('POST', '/v2/installations/activate', [
            'json' => [
                'license_key' => $licenseKey,
                'install_uuid' => $installUuid,
                'domain' => $domain,
                'cms_version' => $cmsVersion,
                'php_version' => $phpVersion,
                'domain_proof' => $domainProof,
            ],
            'headers' => $this->idempotentHeaders(),
        ]);
    }

    /** Only the shape: the platform says whether it knows a key when the site is bound by it. */
    public static function looksLikeKey(#[\SensitiveParameter] string $licenseKey): bool
    {
        return preg_match('/^FL-[0-9a-fA-F]{32}$/D', $licenseKey) === 1;
    }

    public function sync(#[\SensitiveParameter] string $token, array $body): array
    {
        return $this->request('POST', '/v2/installations/sync', [
            'json' => $body,
            'headers' => $this->bearerHeaders($token) + $this->idempotentHeaders(),
        ]);
    }

    public function installationGrant(#[\SensitiveParameter] string $token): array
    {
        return $this->request('POST', '/v2/modules/grant', [
            'headers' => $this->bearerHeaders($token),
            'connect_timeout' => 1,
            'timeout' => 3,
            'allow_redirects' => false,
        ]);
    }

    public function deactivate(#[\SensitiveParameter] string $token): void
    {
        $this->request(
            'POST',
            '/v2/installations/deactivate',
            [
                'headers' => $this->bearerHeaders($token) + $this->idempotentHeaders(),
            ],
            false,
        );
    }

    /**
     * The whole list under `items`: the platform answers in pages, each one is asked in turn. The page count is
     * capped, so a platform that never ends its list cannot hold the request.
     */
    public function catalog(array $query): array
    {
        $items = [];

        for ($asked = 0; $asked < self::CATALOG_PAGES; $asked++) {
            $page = $this->request('GET', '/v2/catalog', [
                'query' => $query,
                'headers' => $this->baseHeaders(),
            ]);
            array_push($items, ...array_values(is_array($page['items'] ?? null) ? $page['items'] : []));
            $cursor = ( $page['has_more'] ?? false ) === true ? $page['next_cursor'] ?? null : null;

            if (!is_string($cursor) || $cursor === '') {
                break;
            }

            $query['cursor'] = $cursor;
        }

        return ['items' => $items];
    }

    /** One product's catalogue page; asked once, so a slow platform costs one timeout, not three. */
    public function catalogPage(string $slug): array
    {
        return $this->request(
            'GET',
            '/v2/catalog/' . rawurlencode($slug),
            [
                'headers' => $this->baseHeaders(),
                'connect_timeout' => 1,
                'timeout' => 2,
            ],
            retry: false,
        );
    }

    public function check(#[\SensitiveParameter] string $token, array $body): array
    {
        return $this->request('POST', '/v2/check', [
            'json' => $body,
            'headers' => $this->bearerHeaders($token),
        ]);
    }

    public function resolve(#[\SensitiveParameter] string $token, array $body): array
    {
        return $this->request('POST', '/v2/resolve', [
            'json' => $body,
            'headers' => $this->bearerHeaders($token) + $this->idempotentHeaders(),
        ]);
    }

    public function manifest(
        #[\SensitiveParameter]
        string $token,
        string $slug,
        string $version,
        ?PackageRuntime $runtime = null,
    ): array {
        $path = '/v2/manifest/' . rawurlencode($slug) . '/' . rawurlencode($version);

        return $this->request('GET', $path, [
            'query' => ( $runtime ?? PackageRuntime::current() )->target(),
            'headers' => $this->bearerHeaders($token),
        ]);
    }

    public function downloadTicket(
        #[\SensitiveParameter]
        string $token,
        string $slug,
        string $version,
        ?PackageRuntime $runtime = null,
    ): array {
        return $this->request('POST', '/v2/download-ticket', [
            'json' => ['slug' => $slug, 'version' => $version] + ( $runtime ?? PackageRuntime::current() )->target(),
            'headers' => $this->bearerHeaders($token) + $this->idempotentHeaders(),
        ]);
    }

    /**
     * Any call on behalf of the installation. `$path` is already checked by the caller.
     *
     * @param array<array-key, mixed> $payload JSON body, or the query of a GET
     */
    public function authorized(
        string $token,
        string $method,
        string $path,
        array $payload = [],
        bool $idempotent = false,
    ): array {
        $options = ['headers' => $this->bearerHeaders($token) + ( $idempotent ? $this->idempotentHeaders() : [] )];
        if ($payload !== []) {
            $options[$method === 'GET' ? 'query' : 'json'] = $payload;
        }

        return $this->request($method, $path, $options);
    }

    public function download(string $ticketUrl, string $destPath): int
    {
        if (!self::isSecureUrl($ticketUrl)) {
            throw new PlatformException('Download address is not https.', 'platform.insecure_url');
        }

        $response = $this->client->request('GET', $ticketUrl, ['sink' => $destPath]);

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            if ($status === 503) {
                $body = (string) file_get_contents($destPath, false, null, 0, 4096);
                $this->throwIfPreparing($response, $body, null);
            }

            throw new PlatformException(
                'CDN download failed with status ' . $status,
                'download.failed',
                null,
                [],
                $status,
            );
        }

        $size = @filesize($destPath);

        return $size === false ? 0 : $size;
    }

    /** One finished engine update; best effort, so short timeouts and no retry. */
    public function updateReport(#[\SensitiveParameter] ?string $token, array $report): void
    {
        $this->request(
            'POST',
            '/v2/core/report',
            [
                'json' => $report,
                'headers' => $token === null ? $this->baseHeaders() : $this->bearerHeaders($token),
                'connect_timeout' => 2,
                'timeout' => 4,
            ],
            false,
            false,
        );
    }

    /**
     * Engine releases newer than the installed one, newest first. Public; the token only says which rollout stage
     * the site belongs to.
     */
    public function coreReleases(string $channel, string $from, #[\SensitiveParameter] ?string $token): array
    {
        return $this->request('GET', '/v2/core/releases', [
            'query' => ['channel' => $channel, 'from' => $from],
            'headers' => $token === null ? $this->baseHeaders() : $this->bearerHeaders($token),
        ]);
    }

    /** A range of a public file; shorter than asked when the connection broke off. */
    public function downloadPart(string $url, int $offset, int $length): string
    {
        if (!self::isSecureUrl($url)) {
            throw new PlatformException('Download address is not https.', 'platform.insecure_url');
        }

        $response = $this->files()->request('GET', $url, [
            'headers' => ['Range' => 'bytes=' . $offset . '-' . ( $offset + $length - 1 )],
            'stream' => true,
            'read_timeout' => 20,
        ]);
        $status = $response->getStatusCode();
        $starts = str_starts_with($response->getHeaderLine('Content-Range'), 'bytes ' . $offset . '-');
        if (!( $status === 206 && $starts ) && !( $status === 200 && $offset === 0 )) {
            throw new PlatformException(
                'CDN download failed with status ' . $status,
                'download.failed',
                null,
                [],
                $status,
            );
        }

        $body = $response->getBody();
        $bytes = '';
        while (strlen($bytes) < $length && !$body->eof()) {
            try {
                $chunk = $body->read($length - strlen($bytes));
            } catch (RuntimeException) {
                break;
            }
            if ($chunk === '') {
                break;
            }
            $bytes .= $chunk;
        }

        return $bytes;
    }

    /** Apart from the API's own circuit breaker: a slow CDN must not close the API for the site. */
    private function files(): Client
    {
        return $this->files ??= OutboundHttp::client('platform_release', [
            'http_errors' => false,
            'connect_timeout' => 5,
            'timeout' => 60,
        ]);
    }

    private function request(
        string $method,
        string $path,
        array $options,
        bool $decode = true,
        bool $retry = true,
    ): array {
        if (!self::isSecureUrl($this->baseUrl)) {
            throw new PlatformException('Platform address must be https.', 'platform.insecure_url');
        }

        $response = $this->send($method, $this->baseUrl . $path, $options, $retry);

        $requestId = $this->logRequestId($method, $path, $response);
        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            $body = (string) $response->getBody();
            $this->throwIfPreparing($response, $body, $requestId);

            throw PlatformException::fromResponse($status, $body, $requestId);
        }

        if (!$decode) {
            return [];
        }

        $decoded = json_decode((string) $response->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Retries a GET or a call carrying an Idempotency-Key on no answer or 5xx; the key in $options
     * is the same on every attempt, so the platform answers a repeat with the first result.
     */
    private function send(string $method, string $url, array $options, bool $retry): ResponseInterface
    {
        $retryable = $retry && ( $method === 'GET' || isset($options['headers']['Idempotency-Key']) );

        for ($attempt = 1;; $attempt++) {
            try {
                $response = $this->client->request($method, $url, $options);
                if (
                    !$retryable
                    || $attempt >= self::ATTEMPTS
                    || $response->getStatusCode() < 500
                    || $response->hasHeader('Retry-After')
                ) {
                    return $response;
                }
            } catch (ConnectException $e) {
                if (!$retryable || $attempt >= self::ATTEMPTS) {
                    throw $e;
                }
            }

            $delay = self::BACKOFF_MS * ( 2 ** ( $attempt - 1 ) );
            ( $this->sleep )(random_int(intdiv($delay, 2), $delay + intdiv($delay, 2)));
        }
    }

    private function throwIfPreparing(ResponseInterface $response, string $body, ?string $requestId): void
    {
        if (
            $response->getStatusCode() === 503
            && ( json_decode($body, true)['code'] ?? null ) === 'release.encoding_pending'
        ) {
            throw new PackagePreparingException($requestId, $response->getHeaderLine('Retry-After'));
        }
    }

    private function logRequestId(string $method, string $path, ResponseInterface $response): ?string
    {
        $requestId = $response->getHeaderLine('X-Request-Id');
        $requestId = $requestId !== '' ? $requestId : null;

        if ($requestId !== null) {
            logs('platform')->info('Platform request', [
                'method' => $method,
                'path' => $path,
                'status' => $response->getStatusCode(),
                'request_id' => $requestId,
            ]);
        }

        return $requestId;
    }

    private function baseHeaders(): array
    {
        return ['Content-Type' => 'application/json; charset=utf-8'];
    }

    private function bearerHeaders(#[\SensitiveParameter] string $token): array
    {
        return $this->baseHeaders() + ['Authorization' => 'Bearer ' . $token];
    }

    private function idempotentHeaders(): array
    {
        return ['Idempotency-Key' => bin2hex(random_bytes(16))];
    }
}
