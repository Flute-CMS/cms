<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Router\Contracts\MiddlewareInterface;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CoreRouteSurfaceContractTest extends IntegrationTestCase
{
    public function test_core_route_actions_point_to_existing_controllers_and_methods(): void
    {
        $routes = $this->bootApp('/admin')->get(RouterInterface::class)->getRoutes();
        $checked = 0;

        foreach ($routes as $name => $route) {
            self::assertValidRouteShape((string) $name, $route);

            if (!self::isCoreRoute($route)) {
                continue;
            }

            self::assertResolvableControllerAction((string) $name, $route);
            $checked++;
        }

        self::assertGreaterThan(
            75,
            $checked,
            'Expected broad core route coverage from the real application bootstrap.',
        );
    }

    public function test_core_route_middleware_entries_are_resolvable(): void
    {
        $router = $this->bootApp('/admin')->get(RouterInterface::class);
        $routes = $router->getRoutes();
        [$aliases, $groups] = self::middlewareMaps($router);
        $checked = 0;

        foreach ($routes as $name => $route) {
            if (!self::isCoreRoute($route)) {
                continue;
            }

            foreach ((array) $route->getDefault('_middleware') as $middleware) {
                self::assertResolvableMiddleware((string) $name, $route, $middleware, $aliases, $groups);
                $checked++;
            }
        }

        self::assertGreaterThan(50, $checked, 'Expected real core route middleware contracts to be exercised.');
    }

    public function test_unsafe_core_routes_require_csrf_except_intentionally_public_entrypoints(): void
    {
        $routes = $this->bootApp('/admin')->get(RouterInterface::class)->getRoutes();

        foreach ($routes as $name => $route) {
            if (!self::isCoreRoute($route)) {
                continue;
            }

            $unsafeMethods = array_diff($route->getMethods(), ['GET', 'HEAD', 'OPTIONS']);
            if ($unsafeMethods === [] || self::isCsrfExemptCoreEntrypoint($route)) {
                continue;
            }

            // The `web` group is csrf + throttle (Router::$middlewareGroups).
            $middleware = (array) $route->getDefault('_middleware');
            self::assertTrue(
                in_array('csrf', $middleware, true) || in_array('web', $middleware, true),
                sprintf('%s %s %s misses csrf middleware.', $name, implode(',', $unsafeMethods), $route->getPath()),
            );
        }
    }

    public function test_admin_routes_are_registered_in_admin_collections_not_front_collections(): void
    {
        $router = $this->bootApp('/admin')->get(RouterInterface::class);
        $frontRoutes = self::combineCollections(
            self::routeCollection($router, 'frontCompilableRoutes'),
            self::routeCollection($router, 'frontDynamicRoutes'),
        );
        $adminRoutes = self::combineCollections(
            self::routeCollection($router, 'adminCompilableRoutes'),
            self::routeCollection($router, 'adminDynamicRoutes'),
        );
        $allRoutes = $router->getRoutes();
        $adminRouteCount = 0;

        foreach ($allRoutes as $name => $route) {
            if (!self::isAdminPath($route->getPath())) {
                continue;
            }

            $adminRouteCount++;
            self::assertNotNull($adminRoutes->get((string) $name), "{$name} should be registered as an admin route.");
            self::assertNull($frontRoutes->get((string) $name), "{$name} leaked into the front route collection.");
        }

        // Low sanity floor: catches a total failure to register admin routes during bootstrap.
        self::assertGreaterThan(
            5,
            $adminRouteCount,
            'Expected admin core routes to be loaded during the admin bootstrap.',
        );
        self::assertGreaterThan(0, $adminRoutes->count(), 'Admin route collection must not be empty.');

        foreach ($frontRoutes as $name => $route) {
            self::assertFalse(
                self::isAdminPath($route->getPath()),
                "{$name} {$route->getPath()} must not be available through the front route collection.",
            );
        }

        foreach ($adminRoutes as $name => $route) {
            self::assertTrue(
                self::isAdminPath($route->getPath()),
                "{$name} {$route->getPath()} must stay in the admin route collection.",
            );
        }
    }

    private static function assertValidRouteShape(string $name, Route $route): void
    {
        self::assertStringStartsWith('/', $route->getPath(), "{$name} route path must be absolute.");
        self::assertStringNotContainsString(
            '\\',
            $route->getPath(),
            "{$name} route path must not contain backslashes.",
        );
        self::assertStringNotContainsString(
            '/../',
            $route->getPath(),
            "{$name} route path must not contain traversal.",
        );
        self::assertNotSame([], $route->getMethods(), "{$name} route must declare at least one HTTP method.");

        foreach ($route->getMethods() as $method) {
            self::assertSame(strtoupper($method), $method, "{$name} has a non-normalized HTTP method.");
        }

        if (in_array('GET', $route->getMethods(), true)) {
            self::assertContains('HEAD', $route->getMethods(), "{$name} GET route must also support HEAD.");
        }
    }

    private static function assertResolvableControllerAction(string $name, Route $route): void
    {
        $controller = $route->getDefault('_controller');
        if ($controller === 'dynamic') {
            return;
        }

        if (is_string($controller) && str_contains($controller, '@')) {
            $controller = explode('@', $controller, 2);
        }

        if (is_array($controller) && isset($controller[0], $controller[1])) {
            $class = is_object($controller[0]) ? $controller[0]::class : $controller[0];
            $method = $controller[1];

            self::assertIsString($class, "{$name} route controller class must be a string.");
            self::assertIsString($method, "{$name} route controller method must be a string.");
            self::assertTrue(class_exists($class), "{$name} points to missing controller {$class}.");
            self::assertTrue(method_exists($class, $method), "{$name} points to missing {$class}::{$method}().");

            return;
        }

        if (is_string($controller) && class_exists($controller)) {
            self::assertTrue(method_exists($controller, '__invoke'), "{$name} invokable controller misses __invoke().");

            return;
        }

        self::fail("{$name} has an unsupported controller action contract.");
    }

    /**
     * @param array<string,class-string> $aliases
     * @param array<string,array<int,string>> $groups
     */
    private static function assertResolvableMiddleware(
        string $name,
        Route $route,
        mixed $middleware,
        array $aliases,
        array $groups,
    ): void {
        if (is_callable($middleware)) {
            return;
        }

        self::assertIsString($middleware, "{$name} {$route->getPath()} middleware must be a string or callable.");
        $alias = str_contains($middleware, ':') ? explode(':', $middleware, 2)[0] : $middleware;
        $alias = trim($alias);

        self::assertNotSame('', $alias, "{$name} {$route->getPath()} has an empty middleware alias.");

        if (isset($groups[$alias])) {
            foreach ($groups[$alias] as $groupMiddleware) {
                self::assertResolvableMiddleware($name, $route, $groupMiddleware, $aliases, $groups);
            }

            return;
        }

        $class = $aliases[$alias] ?? $alias;

        self::assertTrue(
            class_exists($class),
            "{$name} {$route->getPath()} middleware {$middleware} points to missing {$class}.",
        );
        self::assertContains(
            MiddlewareInterface::class,
            class_implements($class),
            "{$name} {$route->getPath()} middleware {$class} must implement MiddlewareInterface.",
        );
    }

    /**
     * @return array{0:array<string,class-string>,1:array<string,array<int,string>>}
     */
    private static function middlewareMaps(RouterInterface $router): array
    {
        $reflection = new ReflectionClass($router);

        $aliases = $reflection->getProperty('middlewareAliases');
        $aliases->setAccessible(true);
        $groups = $reflection->getProperty('middlewareGroups');
        $groups->setAccessible(true);

        return [$aliases->getValue($router), $groups->getValue($router)];
    }

    private static function routeCollection(RouterInterface $router, string $property): RouteCollection
    {
        $reflection = new ReflectionClass($router);
        $routeCollection = $reflection->getProperty($property);
        $routeCollection->setAccessible(true);
        $value = $routeCollection->getValue($router);

        self::assertInstanceOf(RouteCollection::class, $value);

        return $value;
    }

    private static function combineCollections(RouteCollection ...$collections): RouteCollection
    {
        $combined = new RouteCollection();
        foreach ($collections as $collection) {
            $combined->addCollection($collection);
        }

        return $combined;
    }

    private static function isCoreRoute(Route $route): bool
    {
        $controller = $route->getDefault('_controller');
        if ($controller === 'dynamic') {
            return self::isAdminPath($route->getPath());
        }

        if (is_string($controller) && str_contains($controller, '@')) {
            $controller = explode('@', $controller, 2);
        }

        $class = null;
        if (is_array($controller) && isset($controller[0])) {
            $class = is_object($controller[0]) ? $controller[0]::class : $controller[0];
        } elseif (is_string($controller)) {
            $class = $controller;
        }

        return (
            is_string($class)
            && ( str_starts_with($class, 'Flute\\Core\\') || str_starts_with($class, 'Flute\\Admin\\') )
        );
    }

    private static function isAdminPath(string $path): bool
    {
        return $path === '/admin' || str_starts_with($path, '/admin/');
    }

    private static function isCsrfExemptCoreEntrypoint(Route $route): bool
    {
        // Bot API and Discord are authenticated by a secret header or signature; a CSP report is posted by the browser itself, without a token.
        // The social form_post relay only turns the provider's POST into a GET; the OAuth state guards that GET.
        return in_array(
            $route->getPath(),
            [
                '/',
                '/telegram/webhook',
                '/discord/interactions',
                '/csp-report',
                '/social/{provider}',
                '/profile/social/bind/{provider}',
            ],
            true,
        );
    }
}
