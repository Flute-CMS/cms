<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Admin\Middlewares\HasPermissionMiddleware;
use Flute\Core\Router\Middlewares\CanMiddleware;
use Flute\Core\Router\Middlewares\HtmxMiddleware;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Router\Middlewares\TokenMiddleware;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\ErrorHandler;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class MiddlewareBehaviorTest extends FluteTestCase
{
    public function test_token_middleware_rejects_missing_or_malformed_bearer_header(): void
    {
        $middleware = new TestableTokenMiddleware();
        $next = static fn(): Response => new Response('next');

        self::assertSame(401, $middleware->handle(new FluteRequest(), $next)->getStatusCode());

        $malformed = new FluteRequest([], [], [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer ']);

        self::assertSame(401, $middleware->handle($malformed, $next)->getStatusCode());
    }

    public function test_token_middleware_optional_mode_allows_missing_header(): void
    {
        $middleware = new TestableTokenMiddleware();

        $response = $middleware->handle(new FluteRequest(), static fn(): Response => new Response('next'), 'optional');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('next', $response->getContent());
    }

    public function test_htmx_middleware_requires_hx_request_header(): void
    {
        $middleware = new TestableHtmxMiddleware();
        $next = static fn(): Response => new Response('fragment');

        self::assertSame(404, $middleware->handle(new FluteRequest(), $next)->getStatusCode());

        $htmxRequest = new FluteRequest([], [], [], [], [], ['HTTP_HX_REQUEST' => 'true']);
        $response = $middleware->handle($htmxRequest, $next);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('fragment', $response->getContent());
    }

    public function test_can_middleware_rejects_blank_permission_parameter_before_auth_lookup(): void
    {
        $middleware = new CanMiddleware();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Permission parameter is required.');

        $middleware->handle(new FluteRequest(), static fn(): Response => new Response('next'), '   ');
    }

    public function test_admin_permission_middleware_permission_helper_is_stateless(): void
    {
        self::assertSame(['admin.users'], HasPermissionMiddleware::permission('admin.users'));
        self::assertSame(['admin.roles'], HasPermissionMiddleware::permission('admin.roles'));
        self::assertSame(
            ['admin.users', 'admin.roles'],
            HasPermissionMiddleware::permission([
                'admin.users',
                '',
                'admin.roles',
                'admin.users',
            ]),
        );
    }

    public function test_rate_limit_empty_strategy_parameter_falls_back_to_configured_strategy(): void
    {
        $middleware = new ExposedRateLimiterMiddleware();
        $request = new RouterMiddlewareUserRequest(null, ['REMOTE_ADDR' => '10.0.0.5']);

        $key = $middleware->key(
            $request,
            [''],
            [
                'by' => 'ip',
                'key_prefix' => 'rl:',
                'hash_keys' => false,
            ],
        );

        self::assertSame('rl:ip:dashboard:10.0.0.5', $key);
    }

    public function test_rate_limit_ip_user_strategy_uses_guest_marker_without_authenticated_user(): void
    {
        $middleware = new ExposedRateLimiterMiddleware();
        $request = new RouterMiddlewareUserRequest(null, ['REMOTE_ADDR' => '10.0.0.5']);

        $key = $middleware->key(
            $request,
            ['ip_user'],
            [
                'by' => 'ip',
                'key_prefix' => 'rl:',
                'hash_keys' => false,
            ],
        );

        self::assertSame('rl:ip_user:dashboard:10.0.0.5:guest', $key);
    }

    public function test_rate_limit_user_strategy_uses_authenticated_user_id(): void
    {
        $user = new User();
        $user->id = 77;

        $middleware = new ExposedRateLimiterMiddleware();
        $request = new RouterMiddlewareUserRequest($user, ['REMOTE_ADDR' => '10.0.0.5']);

        $key = $middleware->key(
            $request,
            ['user'],
            [
                'by' => 'ip',
                'key_prefix' => 'rl:',
                'hash_keys' => false,
            ],
        );

        self::assertSame('rl:user:dashboard:77', $key);
    }

    public function test_rate_limit_strategies_survive_missing_client_ip(): void
    {
        $middleware = new ExposedRateLimiterMiddleware();
        $request = new RouterMiddlewareUserRequest(null, []);

        $baseConfig = [
            'by' => 'ip',
            'key_prefix' => 'rl:',
            'hash_keys' => false,
        ];

        self::assertSame('rl:ip:dashboard:unknown-ip', $middleware->key($request, ['ip'], $baseConfig));
        self::assertSame('rl:user:dashboard:unknown-ip', $middleware->key($request, ['user'], $baseConfig));
        self::assertSame('rl:ip_user:dashboard:unknown-ip:guest', $middleware->key($request, ['ip_user'], $baseConfig));
    }

    public function test_rate_limit_fail_closed_policy_matches_sensitive_routes(): void
    {
        $config = [
            'fail_closed' => [
                'enabled' => true,
                'routes' => ['login', 'api/lk/handle/*'],
            ],
        ];

        self::assertTrue(( new ExposedRateLimiterMiddleware(routeName: 'login') )->failClosed($config));
        self::assertTrue(( new ExposedRateLimiterMiddleware(routeName: 'api/lk/handle/stripe') )->failClosed($config));
        self::assertFalse(( new ExposedRateLimiterMiddleware(routeName: 'dashboard') )->failClosed($config));
    }
}

final class TestableTokenMiddleware extends TokenMiddleware
{
    protected function error(): ErrorHandler
    {
        return new TestErrorHandler($this);
    }

    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        return new Response($message ?? '', $status);
    }
}

final class TestableHtmxMiddleware extends HtmxMiddleware
{
    protected function error(): ErrorHandler
    {
        return new TestErrorHandler($this);
    }

    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        return new Response($message ?? '', $status);
    }
}

final class TestErrorHandler extends ErrorHandler
{
    public function __construct(
        private BaseMiddleware $testMiddleware,
    ) {
        parent::__construct($testMiddleware);
    }

    public function notFound(?string $message = null): Response
    {
        return $this->testMiddleware->respondWithError($message, 404);
    }

    public function unauthorized(?string $message = null): Response
    {
        return $this->testMiddleware->respondWithError($message, 401);
    }

    public function badRequest(?string $message = null): Response
    {
        return $this->testMiddleware->respondWithError($message, 400);
    }
}

final class ExposedRateLimiterMiddleware extends RateLimiterMiddleware
{
    public function __construct(
        private string $routeName = 'dashboard',
    ) {
        parent::__construct(new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new InMemoryStorage()));
    }

    public function key(FluteRequest $request, array $args, array $config): string
    {
        return $this->getLimiterKey($request, $args, $config);
    }

    public function failClosed(array $config): bool
    {
        return $this->shouldFailClosed(new FluteRequest(), [], $config);
    }

    protected function routeNameOrPath(): string
    {
        return $this->routeName;
    }
}

final class RouterMiddlewareUserRequest extends FluteRequest
{
    public function __construct(
        private ?User $testUser,
        array $server,
    ) {
        parent::__construct([], [], [], [], [], $server);
    }

    public function user(): ?User
    {
        return $this->testUser;
    }
}
