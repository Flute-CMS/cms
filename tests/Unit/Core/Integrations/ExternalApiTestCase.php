<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Closure;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\Steam\SteamApi;
use Flute\Core\Integrations\Steam\SteamKeys;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;

/**
 * Transport over an array cache, a mocked network, an injected clock and a scripted limiter: no container, no sockets.
 */
abstract class ExternalApiTestCase extends FluteTestCase
{
    protected int $now = 1_700_000_000;

    protected ?string $ip = null;

    protected float $remaining = 100.0;

    /** @var ?Closure(list<string>): void throws to refuse a criteria */
    protected ?Closure $limiter = null;

    /** @var list<list<string>> criteria of every real (non-simulated) spend */
    protected array $spent = [];

    /** @var list<array{0: int, 1: int}> */
    protected array $spentLimits = [];

    /** @var list<RequestInterface> */
    protected array $requests = [];

    protected MockHandler $mock;

    protected ExternalApiSpyCache $cache;

    protected ExternalApiRecordingLogger $logger;

    protected ExternalApiRegistry $registry;

    protected string $lockDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = new ExternalApiSpyCache();
        $this->logger = new ExternalApiRecordingLogger();
        $this->lockDir = sys_get_temp_dir() . '/flute-extapi-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->lockDir . '/*') ?: []);
        @rmdir($this->lockDir);

        parent::tearDown();
    }

    /**
     * @param list<mixed> $responses queued answers of the mocked network
     * @param array<string, mixed> $defaults defaults of the `demo` service
     * @param array<string, array<string, mixed>> $config the `resilience.http.services` map
     */
    protected function api(
        array $responses,
        array $defaults = [],
        array $config = [],
        ?callable $auth = null,
        ?callable $register = null,
    ): ExternalApi {
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::tap(function (RequestInterface $request): void {
            $this->requests[] = $request;
        }));

        $clock = fn(): int => $this->now;
        $breaker = new CircuitBreaker($this->cache, [], $clock);

        $this->registry = new ExternalApiRegistry($config);
        $this->registry->register(
            'demo',
            'https://api.example.test/v1',
            $auth,
            $defaults
            + [
                'rate' => ['limit' => 100, 'per' => 60],
                'per_ip' => ['limit' => 30, 'per' => 60],
            ],
        );

        if ($register !== null) {
            $register($this->registry);
        }

        return new ExternalApi(
            $this->registry,
            $this->cache,
            new OutboundHttp([], null, new NullLogger()),
            $breaker,
            function (array $criteria, int $limit, int $per, bool $simulated): float {
                if ($simulated) {
                    return $this->remaining;
                }

                $this->spent[] = $criteria;
                $this->spentLimits[] = [$limit, $per];

                if ($this->limiter !== null) {
                    ( $this->limiter )($criteria);
                }

                return $this->remaining;
            },
            fn(): ?string => $this->ip,
            $clock,
            $this->logger,
            $this->lockDir,
            $stack,
            // Above the 300 ms the helper processes hold a lock, far below the real two seconds.
            0.6,
        );
    }

    /** @param Closure(): (string|list<string>) $keys the main key, or the main and the reserve ones */
    protected function registerSteam(ExternalApiRegistry $registry, Closure $keys): void
    {
        SteamApi::register($registry, static fn(): string => '', keys: $this->steamKeys($keys));
    }

    /** @param Closure(): (string|list<string>) $keys */
    protected function steamKeys(Closure $keys): SteamKeys
    {
        return new SteamKeys(static fn(): array => (array) $keys(), $this->cache, fn(): int => $this->now);
    }

    /** @return list<string> */
    protected function cacheKeys(string $prefix): array
    {
        return array_values(array_filter(
            array_map('strval', array_keys($this->cache->items)),
            static fn(string $key): bool => str_starts_with($key, $prefix),
        ));
    }

    /** @param array<array-key, mixed> $body */
    protected static function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }
}
