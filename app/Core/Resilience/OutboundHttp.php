<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Single factory for outbound HTTP clients.
 *
 * Every client gets mandatory connect/total timeouts: the service's row in config/resilience.php,
 * else the caller's own positive timeout, else 2s/5s. Plus an X-Flute-Service header, an
 * X-Request-Id header when the current request carries one, a structured
 * `outbound.http.timeout` warning on connect/total timeout (then rethrows),
 * and the shared circuit breaker: an open breaker rejects the call
 * with a ConnectException — the same exception a network timeout produces —
 * so adopting services keep their existing network-failure fallbacks intact.
 */
final class OutboundHttp
{
    public const DEFAULT_CONNECT_TIMEOUT = 2.0;

    public const DEFAULT_TIMEOUT = 5.0;

    private static ?self $global = null;

    private array $config;

    private ?CircuitBreaker $breaker;

    private ?LoggerInterface $logger;

    /**
     * @param array $config The `resilience.http` map: top-level connect_timeout/timeout
     *                      defaults plus 'services' => [service => [connect_timeout, timeout]].
     */
    public function __construct(array $config = [], ?CircuitBreaker $breaker = null, ?LoggerInterface $logger = null)
    {
        $this->config = $config;
        $this->breaker = $breaker;
        $this->logger = $logger;
    }

    /**
     * Build a preconfigured Guzzle client for the given logical service.
     *
     * Extra Guzzle options (base_uri, proxy, ...) may be passed; a timeout passed here
     * counts only where the service's config row names none. The handler middleware is always the factory's.
     */
    public static function client(string $service, array $options = []): Client
    {
        return self::global()->make($service, $options);
    }

    public static function global(): self
    {
        if (self::$global === null) {
            self::$global = self::fromAppConfig();
        }

        return self::$global;
    }

    /**
     * Replace (or reset with null) the process-wide factory instance. Tests only.
     */
    public static function setGlobal(?self $factory): void
    {
        self::$global = $factory;
    }

    public function make(string $service, array $options = []): Client
    {
        [$connect, $total] = $this->budget($service, $options);

        // A proxy the service row names (the egress of a closed network) is used unless the caller passes its own.
        $proxy = $this->row($service)['proxy'] ?? null;
        if (!array_key_exists('proxy', $options) && is_string($proxy) && $proxy !== '') {
            $options['proxy'] = $proxy;
        }

        $handler = $options['handler'] ?? null;
        unset($options['handler']);
        $stack = $handler instanceof HandlerStack ? $handler : HandlerStack::create($handler);

        $stack->push(Middleware::mapRequest(function (RequestInterface $request) use ($service): RequestInterface {
            $request = $request->withHeader('X-Flute-Service', $service);
            $requestId = $this->currentRequestId();

            return $requestId === null ? $request : $request->withHeader('X-Request-Id', $requestId);
        }), 'flute_outbound_headers');

        $stack->push($this->resilienceMiddleware($service, (int) round($total * 1000)), 'flute_outbound_resilience');

        return new Client(array_merge($options, [
            'connect_timeout' => $connect,
            'timeout' => $total,
            'handler' => $stack,
        ]));
    }

    /**
     * Resolved [connect_timeout, timeout] budget (seconds) for a service.
     *
     * @param array<array-key, mixed> $caller the caller's Guzzle options; their positive timeouts fill what the row leaves out
     *
     * @return array{0: float, 1: float}
     */
    public function budget(string $service, array $caller = []): array
    {
        $row = $this->row($service);

        $own = static fn(string $key): ?float => is_numeric($caller[$key] ?? null) && (float) $caller[$key] > 0
            ? (float) $caller[$key]
            : null;

        $connect =
            $row['connect_timeout'] ?? $own('connect_timeout') ?? $this->config['connect_timeout']
                ?? self::DEFAULT_CONNECT_TIMEOUT;
        $total = $row['timeout'] ?? $own('timeout') ?? $this->config['timeout'] ?? self::DEFAULT_TIMEOUT;

        return [(float) $connect, (float) $total];
    }

    /**
     * The config row of a service: `payments.stripe` falls back to `payments`, so a family of services shares one row.
     *
     * @return array<array-key, mixed>
     */
    private function row(string $service): array
    {
        return (array) (
            $this->config['services'][$service] ?? $this->config['services'][(string) strstr($service, '.', true)] ?? []
        );
    }

    public function getBreaker(): ?CircuitBreaker
    {
        return $this->breaker;
    }

    private static function fromAppConfig(): self
    {
        $http = [];
        $breaker = null;

        try {
            $http = (array) config('resilience.http', []);
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // No container yet (early bootstrap, unit tests) — built-in defaults.
        }

        try {
            $breaker = new CircuitBreaker(cache(), (array) config('resilience.breaker', []));
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // No shared cache available — run without a breaker.
        }

        return new self($http, $breaker);
    }

    private function resilienceMiddleware(string $service, int $budgetMs): callable
    {
        return fn(callable $next): callable => function (RequestInterface $request, array $options) use (
            $next,
            $service,
            $budgetMs,
        ) {
            if ($this->breaker !== null && !$this->breaker->allow($service)) {
                return Create::rejectionFor(
                    new ConnectException("Outbound circuit open for service [{$service}]", $request),
                );
            }

            return $next($request, $options)->then(function ($response) use ($service) {
                $this->breaker?->success($service);

                return $response;
            }, function ($reason) use ($service, $request, $budgetMs) {
                if ($reason instanceof ConnectException) {
                    $this->breaker?->failure($service);
                    $this->warnTimeout($service, $request->getUri()->getHost(), $budgetMs);
                }

                return Create::rejectionFor($reason);
            });
        };
    }

    private function warnTimeout(string $service, string $host, int $budgetMs): void
    {
        $context = ['service' => $service, 'host' => $host, 'budget_ms' => $budgetMs];

        if ($this->logger !== null) {
            $this->logger->warning('outbound.http.timeout', $context);

            return;
        }

        try {
            logs()->warning('outbound.http.timeout', $context);
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // Logger unavailable — never break the failure path over a log line.
        }
    }

    private function currentRequestId(): ?string
    {
        try {
            if (!function_exists('request')) {
                return null;
            }

            $requestId = request()->attributes->get('request_id');

            return is_string($requestId) && $requestId !== '' ? $requestId : null;
        } catch (Throwable) {
            return null;
        }
    }
}
