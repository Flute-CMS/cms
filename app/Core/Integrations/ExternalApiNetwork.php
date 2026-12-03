<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations;

use Closure;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Services\FileLockService;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The network half of ExternalApi: what must hold before a request leaves (key,
 * breaker, per-IP limit, shared budget, free slot) and how its answer is read.
 * Knows nothing about the cache.
 *
 * @internal use ExternalApi
 */
final class ExternalApiNetwork
{
    private const SLOT_WAIT_MS = 200;

    private const SCALAR_MAX_BYTES = 65536;

    /** @var array<string, Client> */
    private array $clients = [];

    /**
     * @param ?Closure(list<string>, int, int, bool): float $limiter
     * @param ?Closure(): ?string $ip
     * @param Closure(): int $clock
     */
    public function __construct(
        private readonly ExternalApiRegistry $registry,
        private readonly ?OutboundHttp $http,
        private readonly ?CircuitBreaker $breaker,
        private readonly ?Closure $limiter,
        private readonly ?Closure $ip,
        private readonly Closure $clock,
        private readonly ?LoggerInterface $logger,
        private readonly ?string $lockDir,
        private readonly mixed $handler,
        private readonly float $flightWait = 2.0,
    ) {
    }

    /** closed | open | half-open */
    public function breakerState(string $service): string
    {
        return $this->breaker()?->state('extapi.' . $service) ?? CircuitBreaker::STATE_CLOSED;
    }

    /**
     * Use of the service's shared budget. The bucket refills continuously, so
     * `resets_at` is when it is full again.
     *
     * @return array{limit: int, used: int, resets_at: int}
     */
    public function budget(string $service): array
    {
        $rate = $this->registry->definition($service)['rate'];

        $limit = $rate === null ? 0 : (int) $rate['limit'];

        if ($rate === null || $limit < 1) {
            return ['limit' => 0, 'used' => 0, 'resets_at' => $this->now()];
        }

        try {
            $left = (int) floor($this->throttle(['extapi', $service], $limit, (int) $rate['per'], true));
        } catch (Throwable) {
            // Refused or unreadable: either way nothing can be spent right now.
            $left = 0;
        }

        $used = max(0, min($limit, $limit - $left));

        return [
            'limit' => $limit,
            'used' => $used,
            'resets_at' => $this->now() + (int) ceil(( $used * (int) $rate['per'] ) / $limit),
        ];
    }

    /**
     * @param array<string, mixed> $def
     * @param list<int> $missingStatuses
     * @param array{headers?: array<string, string>, query?: array<string, string>} $as the caller's credential
     *
     * @return array<array-key, mixed>|string|null the answer, null = "no such thing", a string = why it failed
     */
    public function request(
        string $service,
        array $def,
        string $path,
        array $query,
        array $missingStatuses,
        array $as = [],
    ): array|string|null {
        $auth = $def['auth'] === null ? [] : $def['auth']();

        if ($auth === null) {
            return 'not_configured';
        }

        $auth = [
            'query' => (array) ( $as['query'] ?? [] ) + (array) ( $auth['query'] ?? [] ),
            'headers' => (array) ( $as['headers'] ?? [] ) + (array) ( $auth['headers'] ?? [] ),
        ];

        $breaker = $this->breaker();
        $breakerKey = 'extapi.' . $service;

        if ($breaker?->state($breakerKey) === CircuitBreaker::STATE_OPEN) {
            return 'circuit_open';
        }

        $ip = $this->ip === null ? null : ( $this->ip )();
        $refused =
            $ip === null || $def['per_ip'] === null
                ? null
                : $this->spend(['extapi', $service, 'ip', $ip], $def['per_ip'], 'ip_limited');
        $refused ??= $def['rate'] === null ? null : $this->spend(['extapi', $service], $def['rate'], 'rate_limited');

        if ($refused !== null) {
            return $refused;
        }

        $slot = $this->slot($service, (int) $def['concurrency']);

        if ($slot === false) {
            return 'rate_limited';
        }

        $limit = $def['max_bytes'] ?? ( $def['scalar'] ? self::SCALAR_MAX_BYTES : null );
        $started = microtime(true);
        // The key travels in the query or a header only: logs carry the path, the status and the time.
        $context = ['service' => $service, 'path' => $path];
        // The slot is held until the body is read: a streamed answer still occupies the connection.
        try {
            try {
                $response = $this->client($service, $def)->get(
                    ltrim($path, '/'),
                    array_filter(
                        [
                            'query' => $query + $auth['query'],
                            'headers' => $auth['headers'],
                            'proxy' => $this->proxy($def['proxy']),
                            // Read as it arrives, so an oversized answer is dropped instead of buffered whole.
                            'stream' => $limit === null ? null : true,
                        ],
                        static fn(mixed $option): bool => $option !== null,
                    ),
                );
            } catch (Throwable $e) {
                $breaker?->failure($breakerKey);
                $this->log('warning', 'extapi.failed', $context + ['error' => $e::class], $started);

                return 'timeout';
            }

            $status = $response->getStatusCode();
            $verdict = $def['judge'] === null ? null : $def['judge']($auth, $status, $path);

            if ($verdict !== null) {
                $this->log('error', 'extapi.failed', $context + ['status' => $status, 'error' => $verdict], $started);

                return $verdict;
            }

            if (in_array($status, $missingStatuses, true)) {
                $breaker?->success($breakerKey);

                return null;
            }

            if ($status === 429 || $status >= 500) {
                $breaker?->failure($breakerKey);
                $this->log('warning', 'extapi.failed', $context + ['status' => $status], $started);

                return $status === 429 ? 'rate_limited' : 'http_5xx';
            }

            if ($status >= 300) {
                // A refused key or a wrong address: retrying will not help, so the breaker stays out of it.
                $this->log('error', 'extapi.failed', $context + ['status' => $status], $started);

                return 'http_4xx';
            }

            try {
                $body = $this->body($response, $limit);
            } catch (Throwable $e) {
                $breaker?->failure($breakerKey);
                $this->log('warning', 'extapi.failed', $context + ['error' => $e::class], $started);

                return 'timeout';
            }
        } finally {
            if (is_resource($slot)) {
                FileLockService::releaseLock($slot);
            }
        }

        if ($body === null) {
            // Retrying fetches the same oversized answer: the breaker stays out of it.
            $this->log('error', 'extapi.failed', $context + ['status' => $status, 'error' => 'too_large'], $started);

            return 'too_large';
        }

        $data = $body === '' || $body === 'null' ? [] : json_decode($body, true);

        if ($def['scalar'] && !is_array($data)) {
            $data = ['value' => $data ?? $body];
        }

        if (!is_array($data)) {
            $breaker?->failure($breakerKey);
            $this->log(
                'warning',
                'extapi.failed',
                $context + ['status' => $status, 'error' => 'bad_response'],
                $started,
            );

            return 'bad_response';
        }

        $breaker?->success($breakerKey);

        return $data === [] ? null : $data;
    }

    /**
     * One fetch per cache record at a time: the others wait here for the first to finish.
     *
     * @return resource|false|null false = still held after the wait, null = locks cannot be kept (nobody waits)
     */
    public function flight(string $name): mixed
    {
        $dir = $this->lockDir();

        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir) || !is_writable($dir)) {
            return null;
        }

        return FileLockService::acquireLockWithWait("{$dir}/{$name}.lock", $this->flightWait);
    }

    /** @param resource|false|null $flight */
    public function land(mixed $flight): void
    {
        if (is_resource($flight)) {
            FileLockService::releaseLock($flight);
        }
    }

    /**
     * @param list<string> $criteria
     * @param array{limit: int, per: int} $limit
     */
    private function spend(array $criteria, array $limit, string $refused): ?string
    {
        try {
            $this->throttle($criteria, (int) $limit['limit'], (int) $limit['per'], false);

            return null;
        } catch (TooManyRequestsException) {
            return $refused;
        } catch (Throwable $e) {
            // An uncounted request could burn the key for the whole site: closed is the safe side.
            $this->log('error', 'extapi.limiter_failed', ['service' => $criteria[1], 'error' => $e::class]);

            return 'limiter_unavailable';
        }
    }

    /** @param list<string> $criteria */
    private function throttle(array $criteria, int $limit, int $per, bool $simulated): float
    {
        return $this->limiter !== null
            ? ( $this->limiter )($criteria, $limit, $per, $simulated)
            // Forced: a site with request throttling switched off still has one key to protect.
            : throttler()->throttle($criteria, $limit, $per, null, $simulated, null, true);
    }

    /**
     * ponytail: file locks, so the cap holds per host; a shared lock when the site spans several.
     *
     * @return resource|false|null null = no cap, false = no free slot
     */
    private function slot(string $service, int $max): mixed
    {
        if ($max < 1) {
            return null;
        }

        $dir = $this->lockDir();
        $deadline = hrtime(true) + ( self::SLOT_WAIT_MS * 1_000_000 );

        do {
            for ($i = 0; $i < $max; $i++) {
                $handle = FileLockService::acquireLock("{$dir}/extapi.{$service}.slot.{$i}.lock");

                if ($handle !== false) {
                    return $handle;
                }
            }

            usleep(20_000);
        } while (hrtime(true) < $deadline);

        return false;
    }

    private function lockDir(): string
    {
        return $this->lockDir ?? storage_path('app/cache/locks');
    }

    /** @return ?string the trimmed body; null = longer than the cap */
    private function body(ResponseInterface $response, ?int $limit): ?string
    {
        if ($limit === null) {
            return trim((string) $response->getBody());
        }

        if ((int) $response->getHeaderLine('Content-Length') > $limit) {
            return null;
        }

        $stream = $response->getBody();
        $body = '';

        while (!$stream->eof() && strlen($body) <= $limit) {
            $chunk = $stream->read($limit + 1 - strlen($body));

            if ($chunk === '') {
                break;
            }

            $body .= $chunk;
        }

        return strlen($body) > $limit ? null : trim($body);
    }

    /** @param array<string, mixed> $def */
    private function client(string $service, array $def): Client
    {
        return $this->clients[$service] ??= ( $this->http ?? OutboundHttp::global() )->make($service, [
            'base_uri' => $def['base_uri'],
            'http_errors' => false,
            'allow_redirects' => false,
        ] + ( $this->handler !== null ? ['handler' => $this->handler] : [] ));
    }

    private function proxy(mixed $proxy): ?string
    {
        if ($proxy instanceof Closure) {
            $proxy = $proxy();
        }

        if (is_array($proxy)) {
            $proxy = $proxy === [] ? null : $proxy[array_rand($proxy)];
        }

        return is_string($proxy) && $proxy !== '' ? $proxy : null;
    }

    /** @param array<string, mixed> $context */
    private function log(string $level, string $message, array $context, ?float $started = null): void
    {
        if ($started !== null) {
            $context['duration_ms'] = (int) round(( microtime(true) - $started ) * 1000);
        }

        try {
            ( $this->logger ?? logs() )->log($level, $message, $context);
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // No logger must never turn a failed lookup into a crash.
        }
    }

    private function breaker(): ?CircuitBreaker
    {
        return $this->breaker ?? ( $this->http ?? OutboundHttp::global() )->getBreaker();
    }

    private function now(): int
    {
        return ( $this->clock )();
    }
}
