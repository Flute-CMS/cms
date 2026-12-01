<?php

declare(strict_types = 1);

namespace Flute\Core\Router {
    function is_debug(): bool
    {
        return true;
    }

    function cache(): object
    {
        return new class() {
            public function callback(string $key, callable $callback, int $ttl): mixed
            {
                return $callback();
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $GLOBALS['route_loader_test_cache'][$key] ?? $default;
            }
        };
    }
}

namespace Flute\Tests\Unit\Core\Router {
    use Flute\Core\Router\Annotations\Middleware;
    use Flute\Core\Router\Annotations\Route as RouteAttribute;
    use Flute\Core\Router\AttributeRouteLoader;
    use Flute\Core\Router\DefinedRoutes;
    use Flute\Core\Router\Route;
    use Flute\Core\Router\Router;
    use Flute\Tests\Support\FluteTestCase;

    final class AttributeRouteLoaderRegistrationTest extends FluteTestCase
    {
        public function test_load_from_class_registers_inherited_routes_middleware_where_and_defaults(): void
        {
            $registeredRoutes = [];
            $router = $this->mockRouter($registeredRoutes);

            $loader = new AttributeRouteLoader($router);
            $count = $loader->loadFromClass(AttributeRouteFixtureController::class);

            self::assertSame(2, $count);
            self::assertCount(2, $registeredRoutes);

            $show = $registeredRoutes[0];
            self::assertSame(['GET'], $show->methods);
            self::assertSame('/api/v1/users/{id}', $show->uri);
            self::assertSame([AttributeRouteFixtureController::class, 'show'], $show->action);
            self::assertSame('api.v1.users.show', $show->route->getSymfonyRoute()->getDefault('_route'));
            self::assertSame(
                [
                    'parent-auth',
                    'method-auth',
                    'parent-route',
                    'child-auth',
                    'route-auth',
                ],
                $show->route->getMiddleware(),
            );
            self::assertSame('\d+', $show->route->getSymfonyRoute()->getRequirement('id'));
            self::assertSame('json', $show->route->getSymfonyRoute()->getDefault('format'));
            self::assertSame('en', $show->route->getSymfonyRoute()->getDefault('locale'));

            $store = $registeredRoutes[1];
            self::assertSame(['POST'], $store->methods);
            self::assertSame('/api/v1/users', $store->uri);
            self::assertSame('api.v1.users.store', $store->route->getSymfonyRoute()->getDefault('_route'));
        }

        public function test_load_from_class_is_idempotent_for_the_same_controller(): void
        {
            $registeredRoutes = [];
            $router = $this->mockRouter($registeredRoutes);
            $loader = new AttributeRouteLoader($router);

            self::assertSame(2, $loader->loadFromClass(AttributeRouteFixtureController::class));
            self::assertSame(0, $loader->loadFromClass(AttributeRouteFixtureController::class));
            self::assertCount(2, $registeredRoutes);
        }

        public function test_outside_debug_mode_definitions_come_from_one_entry_while_the_class_files_are_unchanged(): void
        {
            $files = ( new \Flute\Core\Router\ControllerScanner() )->classFiles(AttributeRouteFixtureController::class);
            self::assertNotSame([], $files);
            $entry = static fn(array $stamp): array => [
                'route_loader_bundle_v2' => [
                    'class:' . AttributeRouteFixtureController::class => [
                        'stamp' => $stamp,
                        'defs' => DefinedRoutes::index([]),
                    ],
                ],
            ];

            try {
                // Same stat as the stored entry: its (empty) list is used, nothing is reflected.
                $GLOBALS['route_loader_test_cache'] = $entry($files);
                $registeredRoutes = [];
                $loader = new AttributeRouteLoader($this->mockRouter($registeredRoutes), null, true);
                self::assertSame(0, $loader->loadFromClass(AttributeRouteFixtureController::class));

                $GLOBALS['route_loader_test_cache'] = $entry(array_map(static fn(): string => '1:1', $files));
                $loader = new AttributeRouteLoader($this->mockRouter($registeredRoutes), null, true);
                self::assertSame(2, $loader->loadFromClass(AttributeRouteFixtureController::class));

                // Checked moments ago: the stored list is trusted even with another stat.
                $stale = $entry(array_map(static fn(): string => '1:1', $files));
                $stale['route_loader_bundle_v2']['class:' . AttributeRouteFixtureController::class]['checked'] = time();
                $GLOBALS['route_loader_test_cache'] = $stale;
                $loader = new AttributeRouteLoader($this->mockRouter($registeredRoutes), null, true);
                self::assertSame(0, $loader->loadFromClass(AttributeRouteFixtureController::class));

                $GLOBALS['route_loader_test_cache'] = [];
                $registeredRoutes = [];
                $loader = new AttributeRouteLoader($this->mockRouter($registeredRoutes), null, true);
                self::assertSame(2, $loader->loadFromClass(AttributeRouteFixtureController::class));
                self::assertSame('/api/v1/users/{id}', $registeredRoutes[0]->uri);
            } finally {
                unset($GLOBALS['route_loader_test_cache']);
            }
        }

        private function mockRouter(array &$registeredRoutes): Router
        {
            $router = $this
                ->getMockBuilder(Router::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['addDefinedRoute'])
                ->getMock();

            // Rebuild the fluent route the definition stands for.
            $router
                ->method('addDefinedRoute')
                ->willReturnCallback(static function (string $className, array $definition) use (
                    &$registeredRoutes,
                ): void {
                    $action = [$className, $definition['method']];
                    $route = new Route((array) $definition['methods'], $definition['uri'], $action);
                    if (!empty($definition['name'])) {
                        $route->name($definition['name']);
                    }
                    $route->middleware($definition['middleware'] ?? []);
                    foreach ($definition['where'] ?? [] as $param => $pattern) {
                        $route->where($param, $pattern);
                    }
                    foreach ($definition['defaults'] ?? [] as $param => $value) {
                        $route->defaults($param, $value);
                    }
                    $registeredRoutes[] = (object) [
                        'methods' => (array) $definition['methods'],
                        'uri' => $definition['uri'],
                        'action' => $action,
                        'route' => $route,
                    ];
                });

            return $router;
        }
    }

    #[RouteAttribute('/api', name: 'api.', middleware: 'parent-route', defaults: ['format' => 'json'])]
    #[Middleware('parent-auth')]
    class AttributeRouteParentFixtureController
    {
    }

    #[RouteAttribute('/v1', name: 'v1.', middleware: 'child-auth', defaults: ['locale' => 'en'])]
    final class AttributeRouteFixtureController extends AttributeRouteParentFixtureController
    {
        #[Middleware('method-auth')]
        #[RouteAttribute('/users/{id}', name: 'users.show', middleware: 'route-auth', where: ['id' => '\d+'])]
        public function show(): void
        {
        }

        #[RouteAttribute('/users', methods: 'POST', name: 'users.store')]
        public function store(): void
        {
        }

        #[RouteAttribute('/static-ignored')]
        public static function ignored(): void
        {
        }
    }
}
