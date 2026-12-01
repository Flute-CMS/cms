<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Api\Auth\TokenAbilityRegistry;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/** Module seams for auth endpoints: fail-closed route registration and explicit-only token abilities. */
final class FailClosedRoutesTest extends FluteTestCase
{
    public function test_registered_patterns_fail_closed_like_configured_ones(): void
    {
        $registry = new FailClosedRoutes();
        $registry->register('mymodule.login.*', '');
        $config = ['fail_closed' => ['enabled' => true, 'routes' => ['login']]];

        self::assertSame(['mymodule.login.*'], $registry->all());
        self::assertTrue($this->limiter($registry, 'mymodule.login.verify')->failClosed($config));
        self::assertTrue($this->limiter($registry, 'login')->failClosed($config));
        self::assertFalse($this->limiter($registry, 'mymodule.news')->failClosed($config));
    }

    private function limiter(FailClosedRoutes $registry, string $route): object
    {
        $factory = new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new InMemoryStorage());

        return new class($factory, $registry, $route) extends RateLimiterMiddleware {
            public function __construct(
                RateLimiterFactory $factory,
                private FailClosedRoutes $registry,
                private string $route,
            ) {
                parent::__construct($factory);
            }

            public function failClosed(array $config): bool
            {
                return $this->shouldFailClosed(new FluteRequest(), [], $config);
            }

            protected function registeredFailClosed(): array
            {
                return $this->registry->all();
            }

            protected function routeNameOrPath(): string
            {
                return $this->route;
            }
        };
    }

    public function test_explicit_ability_is_not_implicit(): void
    {
        $abilities = new TokenAbilityRegistry();
        $abilities->register('profile:read', 'Read profile');
        $abilities->register('game:launcher', 'Launcher', implicit: false);

        self::assertSame(['profile:read'], $abilities->implicit());
        self::assertTrue($abilities->has('game:launcher'));
    }
}
