<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\RouteRegistrationCollisionHost;

/** A route read from attributes lands in the tables exactly as `addRoute()` and the fluent calls after it put it. */
final class DefinedRouteTest extends FluteTestCase
{
    public function test_the_direct_path_leaves_the_same_tables_as_the_fluent_one(): void
    {
        $definitions = [
            [
                'methods' => ['GET'],
                'uri' => '/users/{id}',
                'method' => 'show',
                'name' => 'users.show',
                'middleware' => ['auth', 'can:x'],
                'where' => ['id' => '\d+'],
                'defaults' => ['format' => 'json'],
                'withoutMiddleware' => ['csrf'],
            ],
            ['methods' => ['POST', 'PUT'], 'uri' => 'users/', 'method' => 'store', 'name' => null],
            ['methods' => ['GET'], 'uri' => '/admin/things', 'method' => 'index', 'name' => 'admin.things'],
        ];

        $fluent = new RouteRegistrationCollisionHost();
        $direct = new RouteRegistrationCollisionHost();
        foreach ($definitions as $definition) {
            $route = $fluent->addRoute(
                $definition['methods'],
                $definition['uri'],
                ['App\\Things', $definition['method']],
            );
            if (!empty($definition['name'])) {
                $route->name($definition['name']);
            }
            if (!empty($definition['middleware'])) {
                $route->middleware($definition['middleware']);
            }
            foreach ($definition['where'] ?? [] as $param => $pattern) {
                $route->where($param, $pattern);
            }
            foreach ($definition['defaults'] ?? [] as $param => $value) {
                $route->defaults($param, $value);
            }
            if (!empty($definition['withoutMiddleware'])) {
                $route->withoutMiddleware($definition['withoutMiddleware']);
            }

            $direct->addDefinedRoute('App\\Things', $definition);
        }

        foreach ([
            'routes',
            'frontCompilableRoutes',
            'adminCompilableRoutes',
            'frontDynamicRoutes',
            'adminDynamicRoutes',
        ] as $table) {
            self::assertEquals(self::shape($fluent->{$table}), self::shape($direct->{$table}), $table);
        }
        self::assertCount(3, $direct->routes);
    }

    /** @return array<string, array<int, mixed>> */
    private static function shape(\Symfony\Component\Routing\RouteCollection $routes): array
    {
        $out = [];
        foreach ($routes->all() as $name => $route) {
            $out[$name] = [
                $route->getPath(),
                $route->getDefaults(),
                $route->getRequirements(),
                $route->getOptions(),
                $route->getMethods(),
            ];
        }

        return $out;
    }
}
