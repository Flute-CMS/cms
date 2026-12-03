<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Throwable;

class RateLimiterMiddleware extends BaseMiddleware
{
    protected RateLimiterFactory $rateLimiterFactory;

    protected ?\Psr\Cache\CacheItemPoolInterface $cache;

    /** @var array<string, RateLimiterFactory> Per-process cache of route-level factory instances */
    private static array $factoryCache = [];

    public function __construct(
        RateLimiterFactory $rateLimiterFactory,
        ?\Psr\Cache\CacheItemPoolInterface $cache = null,
    ) {
        $this->rateLimiterFactory = $rateLimiterFactory;
        $this->cache = $cache;
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $config = config('rate_limit', [
            'enabled' => true,
            'policy' => 'fixed_window',
            'limit' => 60,
            'interval' => '1 minute',
            'by' => 'ip',
            'headers' => true,
            'key_prefix' => 'rl:',
            'hash_keys' => true,
            'rate' => [
                'amount' => 1,
            ],
        ]);
        if (!is_array($config)) {
            $config = [];
        }

        if (!(bool) ( $config['enabled'] ?? true )) {
            return $next($request);
        }

        if (in_array($request->getMethod(), ['OPTIONS', 'HEAD'])) {
            return $next($request);
        }

        $key = $this->getLimiterKey($request, $args, $config);
        if (!$this->cache && $this->shouldFailClosed($request, $args, $config)) {
            logs()->error('RateLimiter: shared storage is unavailable for a fail-closed limiter', [
                'route' => $this->routeNameOrPath(),
            ]);

            return $this->error()->custom('Rate limit storage is temporarily unavailable.', 503);
        }

        $limitOverride = isset($args[1]) && is_numeric($args[1]) ? (int) $args[1] : null;
        $intervalOverride = $args[2] ?? null; // seconds or interval string
        $policyOverride = $args[3] ?? null; // 'fixed_window'|'sliding_window'|'token_bucket'

        $weight = isset($args[4]) && is_numeric($args[4]) ? (int) $args[4] : 1;

        if ($limitOverride !== null || $intervalOverride !== null || $policyOverride !== null) {
            $interval = $intervalOverride;
            if ($interval !== null && is_numeric($interval)) {
                $interval = (int) $interval . ' seconds';
            }

            $policy = $policyOverride ?: $config['policy'] ?? 'fixed_window';
            $opts = [
                'id' => 'route:' . $this->routeNameOrPath(),
                'policy' => $policy,
            ];

            $tbAmount = isset($args[5]) && is_numeric($args[5]) ? (int) $args[5] : 1;

            if ($policy === 'token_bucket') {
                $opts['limit'] = $limitOverride ?? $config['limit'] ?? 60; // capacity
                $opts['rate'] = [
                    'interval' => $interval ?: $config['interval'] ?? '1 minute',
                    'amount' => $tbAmount,
                ];
            } else {
                $opts['limit'] = $limitOverride ?? $config['limit'] ?? 60;
                $opts['interval'] = $interval ?: $config['interval'] ?? '1 minute';
            }

            // Keyed by the storage too: a worker that once ran without the shared cache must not stay on in-memory limits.
            $factoryCacheKey = md5(serialize($opts) . ( $this->cache ? 'shared' : 'memory' ));

            if (!isset(self::$factoryCache[$factoryCacheKey])) {
                $storage = $this->cache
                    ? new \Symfony\Component\RateLimiter\Storage\CacheStorage($this->cache)
                    : new \Symfony\Component\RateLimiter\Storage\InMemoryStorage();

                if (!$this->cache) {
                    logs()->warning('RateLimiter: cache storage is not available, using in-memory fallback');
                }

                self::$factoryCache[$factoryCacheKey] = new \Symfony\Component\RateLimiter\RateLimiterFactory(
                    $opts,
                    $storage,
                );
            }

            $factory = self::$factoryCache[$factoryCacheKey];
        } else {
            $factory = $this->rateLimiterFactory;
        }

        try {
            $limit = self::consume($factory, $key, $weight);
        } catch (Throwable $e) {
            // Shared storage (Redis/file) failed mid-request: refuse where the
            // route is fail-closed, otherwise let the request through.
            logs()->error('RateLimiter: storage failure', [
                'route' => $this->routeNameOrPath(),
                'exception' => $e->getMessage(),
            ]);

            return $this->shouldFailClosed($request, $args, $config)
                ? $this->error()->custom('Rate limit storage is temporarily unavailable.', 503)
                : $next($request);
        }

        if (!$limit->isAccepted()) {
            return $this->tooMany($request, $limit, $config);
        }

        $response = $next($request);

        $sendHeaders = (bool) ( $config['headers'] ?? true );
        if ($response instanceof Response && $sendHeaders) {
            $this->attachHeaders($response, $limit);
        }

        return $response;
    }

    /** The storage reads, then writes: without the lock, parallel requests spend the same token and the limit never trips. */
    private static function consume(RateLimiterFactory $factory, string $key, int $weight): RateLimit
    {
        $lock = @fopen(storage_path('app/rate-limit-' . ( crc32($key) % 16 ) . '.lock'), 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
        }

        try {
            return $factory->create($key)->consume($weight);
        } finally {
            if ($lock !== false) {
                fclose($lock);
            }
        }
    }

    protected function getLimiterKey(FluteRequest $request, array $args, array $config): string
    {
        $allowedStrategies = ['ip', 'user', 'ip_user', 'bearer'];
        $configuredStrategy = trim((string) ( $config['by'] ?? 'ip' ));
        $strategy = trim((string) ( $args[0] ?? $configuredStrategy ));
        if ($strategy === '') {
            $strategy = $configuredStrategy;
        }
        if (!in_array($strategy, $allowedStrategies, true)) {
            $strategy = in_array($configuredStrategy, $allowedStrategies, true) ? $configuredStrategy : 'ip';
        }

        $prefix = $config['key_prefix'] ?? 'rl:';
        $route = $this->routeNameOrPath();
        $clientIp = $request->getClientIp() ?: 'unknown-ip';

        if ($strategy === 'bearer') {
            // One budget per machine credential (an API key, or the key id a game server signs
            // with), so many servers behind one host IP do not share a limit. Neither → IP.
            $bearer = $request->getAuthorizationBearerToken();
            $keyId = (string) $request->headers->get(LinkSignature::HEADER_KEY, '');
            $subject = match (true) {
                is_string($bearer) && $bearer !== '' => 'b:' . hash('sha256', $bearer),
                $keyId !== '' => 'k:' . $keyId,
                default => $clientIp,
            };
        } elseif ($strategy === 'user') {
            $subject = $request->user() ? (string) $request->user()->id : $clientIp;
        } elseif ($strategy === 'ip_user') {
            $subject = $clientIp . ':' . ( $request->user()->id ?? 'guest' );
        } else {
            $subject = $clientIp;
        }

        if ($config['hash_keys'] ?? true) {
            $algo = \in_array('xxh3', hash_algos(), true) ? 'xxh3' : 'sha256';
            $subject = hash($algo, $subject);
        }

        return "{$prefix}{$strategy}:{$route}:{$subject}";
    }

    protected function shouldFailClosed(FluteRequest $request, array $args, array $config): bool
    {
        $policy = $config['fail_closed'] ?? [];
        if (!is_array($policy)) {
            return false;
        }

        $enabled = $policy['enabled'] ?? false;
        if (!( $enabled === true || $enabled === 1 || $enabled === '1' )) {
            return false;
        }

        // Most routes carry an auto-generated `route_<md5>` name, so patterns
        // like `login` or `payment/*` must also be matched against the path.
        $candidates = array_unique([trim($this->routeNameOrPath(), '/'), trim($request->getPathInfo(), '/')]);
        $routes = $policy['routes'] ?? [];
        $keys = $policy['keys'] ?? [];
        $patterns = array_merge(
            is_array($routes) ? $routes : [],
            is_array($keys) ? $keys : [],
            $this->registeredFailClosed(),
        );

        foreach ($patterns as $pattern) {
            if (!is_string($pattern) || $pattern === '') {
                continue;
            }

            foreach ($candidates as $candidate) {
                if ($this->matchesFailClosedPattern($candidate, trim($pattern, '/'))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> patterns modules registered in {@see FailClosedRoutes} */
    protected function registeredFailClosed(): array
    {
        try {
            $registry = app(FailClosedRoutes::class);

            return $registry instanceof FailClosedRoutes ? $registry->all() : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function matchesFailClosedPattern(string $value, string $pattern): bool
    {
        if ($value === $pattern) {
            return true;
        }

        $regex = '/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/';

        return preg_match($regex, $value) === 1;
    }

    protected function routeNameOrPath(): string
    {
        try {
            $route = router()->getCurrentRoute();

            return $route?->getName() ?: trim(request()->getPathInfo(), '/') ?: 'root';
        } catch (Throwable) {
            return trim(request()->getPathInfo(), '/') ?: 'root';
        }
    }

    /**
     * @param Response  $response
     * @param RateLimit $limit
     */
    protected function attachHeaders($response, $limit): void
    {
        $limitTotal = method_exists($limit, 'getLimit') ? $limit->getLimit() : (int) config('rate_limit.limit', 60);
        $remaining = method_exists($limit, 'getRemainingTokens') ? $limit->getRemainingTokens() : null;

        $headers = ['X-RateLimit-Limit' => (string) $limitTotal];
        if ($remaining !== null) {
            $headers['X-RateLimit-Remaining'] = (string) max(0, $remaining);
        }

        $reset = method_exists($limit, 'getRetryAfter') ? $limit->getRetryAfter() : null;
        if ($reset instanceof \DateTimeInterface) {
            // Retry-After only on the refusal itself: on a 200 it tells caches and clients to back off.
            $headers['X-RateLimit-Reset'] = (string) $reset->getTimestamp();
        }

        $policy = method_exists($limit, 'getPolicy') ? $limit->getPolicy() : null;
        if ($policy) {
            $headers['X-RateLimit-Policy'] = $policy;
        }

        if (method_exists($response, 'withHeaders')) {
            $response->withHeaders($headers);
        } elseif (property_exists($response, 'headers')) {
            foreach ($headers as $k => $v) {
                $response->headers->set($k, $v);
            }
        }
    }

    /**
     * The versioned REST surface (`/api/v1/*`, `/oauth/*`) is a contract: every
     * body there is `{data, meta, errors}`, so its refusal is too. Everything
     * else this middleware guards is an HTML page or a legacy JSON endpoint and
     * keeps the existing `respondWithError()` behaviour untouched.
     */
    protected function isApiRequest(FluteRequest $request): bool
    {
        $path = '/' . ltrim($request->getPathInfo(), '/');

        return $path === '/api/v1' || str_starts_with($path, '/api/v1/') || str_starts_with($path, '/oauth/');
    }

    protected function apiTooMany(): JsonResponse
    {
        $envelope = ApiResponse::fromException(ApiException::tooManyRequests());

        return new JsonResponse($envelope->toArray(), $envelope->status);
    }

    /**
     * @param RateLimit $limit
     */
    protected function tooMany(FluteRequest $request, $limit, array $config): Response
    {
        $retryAfter = method_exists($limit, 'getRetryAfter') ? $limit->getRetryAfter() : null;
        $seconds = $retryAfter instanceof \DateTimeInterface ? max(1, $retryAfter->getTimestamp() - time()) : 60;

        try {
            $resp = $this->isApiRequest($request) ? $this->apiTooMany() : $this->error()->tooManyRequests();
        } catch (HttpException $e) {
            // The HTML refusal is thrown and rendered later — hand it the headers.
            $probe = new Response();
            $this->attachHeaders($probe, $limit);
            $probe->headers->set('Retry-After', (string) $seconds);

            throw new HttpException(
                429,
                $e->getMessage(),
                $e,
                array_intersect_key(
                    $probe->headers->all(),
                    array_flip([
                        'retry-after',
                        'x-ratelimit-limit',
                        'x-ratelimit-remaining',
                        'x-ratelimit-reset',
                        'x-ratelimit-policy',
                    ]),
                ),
            );
        }

        $this->attachHeaders($resp, $limit);

        $resp->headers->set('Retry-After', (string) $seconds);
        if ($retryAfter instanceof \DateTimeInterface) {
            $resp->headers->set('X-RateLimit-Reset', (string) $retryAfter->getTimestamp());
        }

        return $resp;
    }
}
