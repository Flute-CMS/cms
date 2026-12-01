<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Fail-closed seam: with no shared cache and a critical route, the middleware denies with 503 before creating any limiter or calling $next.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RateLimitFailClosedIntegrationTest extends IntegrationTestCase
{
    public function test_fail_closed_is_armed_for_login_route_in_real_config(): void
    {
        $this->bootApp('/login');

        self::assertTrue(
            (bool) config('rate_limit.fail_closed.enabled'),
            'fail_closed must be enabled in config/rate_limit.php for the security seam to be armed.',
        );
        self::assertContains(
            'login',
            config('rate_limit.fail_closed.routes'),
            "'login' must be listed as a fail-closed route.",
        );
    }

    public function test_critical_route_is_denied_503_when_shared_storage_unavailable(): void
    {
        $app = $this->bootApp('/login');
        // Boot the ORM as the convention tests do; fail-closed itself does no storage I/O.
        $app->get(DatabaseConnection::class)->getOrm();

        $req = FluteRequest::create('/login', 'POST');
        // JSON Accept => respondWithError() returns a JsonResponse(503) instead of
        // throwing, giving a clean assertable return value.
        $req->headers->set('Accept', 'application/json');

        // The middleware's routeNameOrPath() and respondWithError() both resolve
        // FluteRequest from the container via the global request() helper, so
        // overriding the container binding makes them see this critical path.
        $app->bind(FluteRequest::class, $req);

        $called = false;
        $next = static function ($r) use (&$called): Response {
            $called = true;

            return new Response('OK', 200);
        };

        $middleware = $this->nullCacheMiddleware();

        $response = $middleware->handle($req, $next);

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(
            503,
            $response->getStatusCode(),
            'Critical route must be denied with 503 when storage is unavailable.',
        );

        $body = json_decode($response->getContent(), true);
        self::assertIsArray($body);
        self::assertArrayHasKey('error', $body);
        self::assertSame(
            'Rate limit storage is temporarily unavailable.',
            $body['error'],
            'Body must carry the fail-closed message.',
        );

        self::assertFalse(
            $called,
            '$next must NOT be invoked on the fail-closed branch (request denied, not allowed).',
        );
    }

    public function test_the_cookie_choice_journal_takes_no_row_without_shared_storage(): void
    {
        $app = $this->bootApp('/legal/cookie-consent', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();

        $req = FluteRequest::create('/legal/cookie-consent', 'POST');
        $req->headers->set('Accept', 'application/json');
        $app->bind(FluteRequest::class, $req);

        $called = false;
        $response = $this->nullCacheMiddleware()->handle(
            $req,
            static function () use (&$called): Response {
                $called = true;

                return new Response('', 204);
            },
            'ip',
            '20',
            '60',
        );

        self::assertSame(503, $response->getStatusCode());
        self::assertFalse($called, 'an unlimited open endpoint must not write to the journal');
    }

    public function test_non_critical_route_is_allowed_when_storage_unavailable(): void
    {
        $app = $this->bootApp('/login');
        $app->get(DatabaseConnection::class)->getOrm();

        // Root path => routeNameOrPath() returns 'root', which is NOT in the
        // fail_closed routes/keys patterns, so the middleware must degrade to an
        // in-memory limiter and allow the request (no blanket null-cache 503).
        $req = FluteRequest::create('/', 'GET');
        $app->bind(FluteRequest::class, $req);

        $called = false;
        $next = static function ($r) use (&$called): Response {
            $called = true;

            return new Response('OK', 200);
        };

        $middleware = $this->nullCacheMiddleware();

        $response = $middleware->handle($req, $next);

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(
            200,
            $response->getStatusCode(),
            'Non-critical route must be allowed (degrade-and-allow) even with null cache.',
        );
        self::assertTrue($called, '$next MUST be invoked for a non-critical route.');
    }

    /**
     * Middleware with no cache: the factory is required by the signature but unused on the fail-closed branch.
     */
    private function nullCacheMiddleware(): RateLimiterMiddleware
    {
        $factory = new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 60,
            'interval' => '1 minute',
        ], new InMemoryStorage());

        return new RateLimiterMiddleware($factory, null);
    }
}
