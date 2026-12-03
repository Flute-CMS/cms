<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionProperty;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Route limits (throttle:ip,N,60) must hold across requests: autowiring skipped the optional $cache, so every limit ran on per-request memory and never tripped.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RateLimitPersistenceIntegrationTest extends IntegrationTestCase
{
    public function test_container_injects_the_shared_cache(): void
    {
        $app = $this->bootApp('/');

        $middleware = $app->make(RateLimiterMiddleware::class);

        self::assertNotNull(
            ( new ReflectionProperty(RateLimiterMiddleware::class, 'cache') )->getValue($middleware),
            'The throttle middleware must get the shared cache, not fall back to in-memory storage.',
        );
    }

    public function test_route_limit_trips_on_the_request_after_the_limit_across_processes(): void
    {
        $this->bootApp('/');
        $dir = sys_get_temp_dir() . '/flute-rl-' . bin2hex(random_bytes(4));

        try {
            for ($i = 1; $i <= 3; $i++) {
                $response = $this->freshRequest($dir);
                self::assertSame(200, $response->getStatusCode(), "request {$i} is within the limit");
                self::assertSame('3', $response->headers->get('X-RateLimit-Limit'));
                self::assertSame((string) ( 3 - $i ), $response->headers->get('X-RateLimit-Remaining'));
                self::assertNull($response->headers->get('Retry-After'));
            }

            $refused = $this->freshRequest($dir);
            self::assertSame(429, $refused->getStatusCode());
            self::assertSame('3', $refused->headers->get('X-RateLimit-Limit'));
            self::assertSame('0', $refused->headers->get('X-RateLimit-Remaining'));
            self::assertNotNull($refused->headers->get('Retry-After'));
        } finally {
            ( new FilesystemAdapter('rl', 0, $dir) )->clear();
        }
    }

    /**
     * One request: a new middleware and adapter over the same directory, so only shared storage carries the count.
     */
    private function freshRequest(string $dir): Response
    {
        ( new ReflectionProperty(RateLimiterMiddleware::class, 'factoryCache') )->setValue(null, []);

        $middleware = new class(
            new RateLimiterFactory([
                'id' => 'global',
                'policy' => 'fixed_window',
                'limit' => 600,
                'interval' => '1 minute',
            ], new InMemoryStorage()),
            new FilesystemAdapter('rl', 0, $dir),
        ) extends RateLimiterMiddleware {
            protected function routeNameOrPath(): string
            {
                return 'api.v1.probe';
            }
        };

        $request = FluteRequest::create('/api/v1/probe', 'GET', server: ['REMOTE_ADDR' => '203.0.113.7']);

        return $middleware->handle($request, static fn(): Response => new Response('ok'), 'ip', '3', '60');
    }
}
