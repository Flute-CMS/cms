<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Closure;
use DI\Container;
use Flute\Core\Router\Concerns\HandlesMiddlewareResolution;
use Flute\Core\Router\Contracts\MiddlewareInterface;
use Flute\Core\Router\Contracts\RouteInterface;
use Flute\Core\Router\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route as SymfonyRoute;

final class MiddlewareResolutionTest extends FluteTestCase
{
    public function test_callable_middleware_is_preserved_when_resolving_route_stack(): void
    {
        $callable = static fn(FluteRequest $request, callable $next): Response => $next($request);
        $route = new Route(['GET'], '/callable-middleware', static fn(): Response => new Response('ok'));
        $route->middleware([$callable]);

        $resolver = new TestableMiddlewareResolver(new Container());
        $resolved = $resolver->resolve($route);

        self::assertCount(1, $resolved);
        self::assertSame($callable, $resolved[0]);
    }

    public function test_middleware_parameters_are_trimmed_and_empty_segments_are_ignored(): void
    {
        CapturingMiddleware::$args = [];

        $container = new Container();
        $container->set(CapturingMiddleware::class, new CapturingMiddleware());

        $route = new Route(['GET'], '/params', static fn(): Response => new Response('ok'));
        $route->middleware('capture: first , ,second,  ');

        $resolver = new TestableMiddlewareResolver($container);
        $resolved = $resolver->resolve($route);

        $response = $resolved[0](new FluteRequest(), static fn(): Response => new Response('ok'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['first', 'second'], CapturingMiddleware::$args);
    }

    public function test_groups_expand_and_excluded_middleware_is_removed_before_resolution(): void
    {
        CapturingMiddleware::$args = [];
        NamedMiddleware::$calls = [];

        $container = new Container();
        $container->set(CapturingMiddleware::class, new CapturingMiddleware());
        $container->set(NamedMiddleware::class, new NamedMiddleware());
        $container->set(SkippedMiddleware::class, new SkippedMiddleware());

        $route = new Route(['GET'], '/admin/widgets', static fn(): Response => new Response('ok'));
        $route->middleware(['admin', 'capture:allowed']);
        $route->withoutMiddleware(['csrf', 'skip']);

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => ['skip', 'capture:default'],
            'admin' => ['csrf', 'named'],
        ]);

        $response = new Response('ok');
        foreach ($resolver->resolve($route) as $middleware) {
            $response = $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['allowed'], CapturingMiddleware::$args);
        self::assertSame(['named'], NamedMiddleware::$calls);
    }

    public function test_identical_entries_from_group_and_route_run_once(): void
    {
        NamedMiddleware::$calls = [];

        $container = new Container();
        $container->set(NamedMiddleware::class, new NamedMiddleware());

        $route = new Route(['GET'], '/deduped', static fn(): Response => new Response('ok'));
        $route->middleware('named');

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => ['named'],
        ]);

        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame(['named'], NamedMiddleware::$calls);
    }

    public function test_parameterized_variants_are_not_deduped(): void
    {
        CapturingMiddleware::$args = [];

        $container = new Container();
        $container->set(CapturingMiddleware::class, new CapturingMiddleware());

        $route = new Route(['GET'], '/params-distinct', static fn(): Response => new Response('ok'));
        $route->middleware(['capture:first', 'capture:second']);

        $resolver = new TestableMiddlewareResolver($container);

        $captured = [];
        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
            $captured[] = CapturingMiddleware::$args;
        }

        self::assertSame([['first'], ['second']], $captured);
    }

    public function test_route_throttle_replaces_the_default_group_throttle(): void
    {
        $container = new Container();
        $container->set(CapturingMiddleware::class, new CapturingMiddleware());

        $route = new Route(['GET'], '/throttled', static fn(): Response => new Response('ok'));
        $route->middleware('throttle:ip,30,60');

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups(['default' => ['throttle']]);

        $captured = [];
        foreach ($resolver->resolve($route) as $middleware) {
            CapturingMiddleware::$args = [];
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
            $captured[] = CapturingMiddleware::$args;
        }

        self::assertSame(
            [['ip', '30', '60']],
            $captured,
            'Only the route limiter runs; its headers are not overwritten.',
        );
    }

    public function test_exclusion_strips_middleware_pulled_in_via_group_expansion(): void
    {
        NamedMiddleware::$calls = [];
        SkippedMiddleware::$calls = [];

        $container = new Container();
        $container->set(NamedMiddleware::class, new NamedMiddleware());
        $container->set(SkippedMiddleware::class, new SkippedMiddleware());

        $route = new Route(['GET'], '/group-excluded', static fn(): Response => new Response('ok'));
        $route->middleware('bundle');
        $route->withoutMiddleware('skip');

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => [],
            'bundle' => ['skip', 'named'],
        ]);

        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame([], SkippedMiddleware::$calls);
        self::assertSame(['named'], NamedMiddleware::$calls);
    }

    public function test_game_link_routes_skip_the_closed_site_page(): void
    {
        NamedMiddleware::$calls = [];
        SkippedMiddleware::$calls = [];

        $container = new Container();
        $container->set(NamedMiddleware::class, new NamedMiddleware());
        $container->set(SkippedMiddleware::class, new SkippedMiddleware());

        $route = new Route(['GET'], '/api/v1/link/sync', static fn(): Response => new Response('ok'));
        $route->middleware('link.sign');

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups(['default' => ['maintenance']]);

        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame([], SkippedMiddleware::$calls);
        self::assertSame(['named'], NamedMiddleware::$calls);
    }

    public function test_resolution_cache_is_scoped_per_router_instance(): void
    {
        $container = new Container();
        $container->set(NamedMiddleware::class, new NamedMiddleware());
        $container->set(SkippedMiddleware::class, new SkippedMiddleware());

        $routeA = new Route(['GET'], '/shared-name', static fn(): Response => new Response('ok'));
        $routeA->name('shared.name');
        $routeA->middleware('named');

        $routeB = new Route(['GET'], '/shared-name', static fn(): Response => new Response('ok'));
        $routeB->name('shared.name');
        $routeB->middleware(['named', 'skip']);

        $resolverA = new TestableMiddlewareResolver($container);
        $resolverB = new TestableMiddlewareResolver($container);

        self::assertCount(1, $resolverA->resolve($routeA));
        self::assertCount(2, $resolverB->resolve($routeB));
    }

    public function test_global_csrf_is_prepended_to_unsafe_routes(): void
    {
        OrderedMiddleware::$calls = [];

        $container = new Container();
        $container->set(OrderedMiddleware::class, new OrderedMiddleware('csrf'));
        $container->set(SecondOrderedMiddleware::class, new SecondOrderedMiddleware());
        $container->set(SkippedMiddleware::class, new SkippedMiddleware());

        $route = new Route(['POST'], '/unsafe', static fn(): Response => new Response('ok'));

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => ['named-order'],
        ]);

        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame(['csrf', 'named'], OrderedMiddleware::$calls);
    }

    public function test_global_csrf_reaches_a_route_rebuilt_from_its_matched_symfony_route(): void
    {
        OrderedMiddleware::$calls = [];

        $container = new Container();
        $container->set(OrderedMiddleware::class, new OrderedMiddleware('csrf'));
        $container->set(SecondOrderedMiddleware::class, new SecondOrderedMiddleware());

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups(['default' => ['named-order']]);

        $route = new Route([], '', static fn(): Response => new Response('ok'));
        $route->setSymfonyRoute(new SymfonyRoute('/profile/save', methods: ['POST']));

        $api = new Route([], '', static fn(): Response => new Response('ok'));
        $api->setSymfonyRoute(new SymfonyRoute('/api/v1/things', methods: ['POST']));

        foreach ([$route, $api] as $each) {
            foreach ($resolver->resolve($each) as $middleware) {
                $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
            }
        }

        self::assertSame(['csrf', 'named', 'named'], OrderedMiddleware::$calls);
    }

    public function test_global_csrf_is_not_added_to_safe_or_token_routes(): void
    {
        OrderedMiddleware::$calls = [];

        $container = new Container();
        $container->set(OrderedMiddleware::class, new OrderedMiddleware('csrf'));
        $container->set(SecondOrderedMiddleware::class, new SecondOrderedMiddleware());

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => ['named-order'],
        ]);

        foreach ($resolver->resolve(
            new Route(['GET'], '/safe', static fn(): Response => new Response('ok')),
        ) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        $tokenRoute = new Route(['POST'], '/api', static fn(): Response => new Response('ok'));
        $tokenRoute->middleware('token');

        foreach ($resolver->resolve($tokenRoute) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame(['named', 'named'], OrderedMiddleware::$calls);
    }

    public function test_global_csrf_respects_explicit_route_exclusion(): void
    {
        OrderedMiddleware::$calls = [];

        $container = new Container();
        $container->set(OrderedMiddleware::class, new OrderedMiddleware('csrf'));
        $container->set(SecondOrderedMiddleware::class, new SecondOrderedMiddleware());

        $route = new Route(['POST'], '/webhook', static fn(): Response => new Response('ok'));
        $route->withoutMiddleware('csrf');

        $resolver = new TestableMiddlewareResolver($container);
        $resolver->setGroups([
            'default' => ['named-order'],
        ]);

        foreach ($resolver->resolve($route) as $middleware) {
            $middleware(new FluteRequest(), static fn(): Response => new Response('ok'));
        }

        self::assertSame(['named'], OrderedMiddleware::$calls);
    }
}

final class TestableMiddlewareResolver
{
    use HandlesMiddlewareResolution {
        gatherMiddleware as public resolveCurrentMiddleware;
    }

    protected array $middlewareGroups = [
        'default' => [],
    ];

    protected array $middlewareAliases = [
        'capture' => CapturingMiddleware::class,
        'throttle' => CapturingMiddleware::class,
        'named' => NamedMiddleware::class,
        'skip' => SkippedMiddleware::class,
        'csrf' => OrderedMiddleware::class,
        'named-order' => SecondOrderedMiddleware::class,
        'token' => SkippedMiddleware::class,
        'maintenance' => SkippedMiddleware::class,
        'link.sign' => NamedMiddleware::class,
    ];

    protected ?RouteInterface $currentRoute = null;

    public function __construct(
        protected Container $container,
    ) {
    }

    public function resolve(RouteInterface $route): array
    {
        $this->currentRoute = $route;

        return $this->resolveCurrentMiddleware();
    }

    public function setGroups(array $groups): void
    {
        $this->middlewareGroups = $groups;
    }
}

final class CapturingMiddleware implements MiddlewareInterface
{
    public static array $args = [];

    public function handle(FluteRequest $request, Closure $next, ...$args): Response
    {
        self::$args = $args;

        return $next($request);
    }
}

final class NamedMiddleware implements MiddlewareInterface
{
    public static array $calls = [];

    public function handle(FluteRequest $request, Closure $next, ...$args): Response
    {
        self::$calls[] = 'named';

        return $next($request);
    }
}

final class SkippedMiddleware implements MiddlewareInterface
{
    public static array $calls = [];

    public function handle(FluteRequest $request, Closure $next, ...$args): Response
    {
        self::$calls[] = 'skipped';

        return $next($request);
    }
}

final class OrderedMiddleware implements MiddlewareInterface
{
    public static array $calls = [];

    public function __construct(
        private string $name = 'ordered',
    ) {
    }

    public function handle(FluteRequest $request, Closure $next, ...$args): Response
    {
        self::$calls[] = $this->name;

        return $next($request);
    }
}

final class SecondOrderedMiddleware implements MiddlewareInterface
{
    public function handle(FluteRequest $request, Closure $next, ...$args): Response
    {
        OrderedMiddleware::$calls[] = 'named';

        return $next($request);
    }
}
