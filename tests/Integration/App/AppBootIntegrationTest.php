<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\App;

use Closure;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AppBootIntegrationTest extends IntegrationTestCase
{
    public function test_application_boots_with_real_container_config_and_routes(): void
    {
        $app = $this->bootApp();

        self::assertTrue($app->isBooted());
        self::assertTrue(function_exists('config'));
        self::assertTrue(function_exists('is_installed'));
        self::assertTrue($app->has(RouterInterface::class));
        self::assertTrue($app->has(DatabaseManager::class));

        $routes = $app->get(RouterInterface::class)->getRoutes();

        self::assertGreaterThan(0, $routes->count());
        self::assertArrayHasKey('pages.offline', iterator_to_array($routes));
    }

    public function test_default_database_accepts_read_only_select(): void
    {
        $app = $this->bootApp();
        $database = $app->get(DatabaseManager::class)->database();

        $value = $database->query('SELECT 1')->fetchColumn();

        self::assertSame(1, (int) $value);
    }

    public function test_registered_array_controllers_point_to_existing_methods(): void
    {
        $app = $this->bootApp();
        $routes = $app->get(RouterInterface::class)->getRoutes();

        foreach ($routes as $name => $route) {
            $controller = $route->getDefault('_controller');
            if ($controller instanceof Closure || is_string($controller)) {
                continue;
            }

            self::assertIsArray($controller, "Route {$name} has unsupported controller definition.");
            self::assertCount(2, $controller, "Route {$name} has malformed controller callable.");

            [$class, $method] = $controller;
            $className = is_object($class) ? $class::class : $class;

            self::assertTrue(class_exists($className), "Route {$name} controller {$className} is missing.");
            self::assertTrue(
                method_exists($className, (string) $method),
                "Route {$name} controller {$className}::{$method} is missing.",
            );
        }
    }
}
