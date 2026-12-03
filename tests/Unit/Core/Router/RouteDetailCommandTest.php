<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Console\Command\RouteDetailCommand;
use Flute\Core\Router\Router;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;

final class RouteDetailCommandTest extends FluteTestCase
{
    public function test_every_route_sharing_the_path_is_reported(): void
    {
        $tester = $this->run_command('/twin', [
            'twin.first' => $this->symfonyRoute('/twin', ['GET'], ['FirstController', 'index']),
            'twin.second' => $this->symfonyRoute('/twin', ['POST'], ['SecondController', 'store']),
            'other' => $this->symfonyRoute('/other', ['GET'], ['OtherController', 'index']),
        ]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());

        $display = $tester->getDisplay();
        self::assertStringContainsString("2 routes share the path '/twin'", $display);
        self::assertStringContainsString('twin.first', $display);
        self::assertStringContainsString('twin.second', $display);
        self::assertStringContainsString('FirstController@index', $display);
        self::assertStringContainsString('SecondController@store', $display);
        self::assertStringNotContainsString('other', $display);
    }

    public function test_single_match_is_reported_without_a_collision_notice(): void
    {
        $tester = $this->run_command('/solo', [
            'solo' => $this->symfonyRoute('/solo', ['GET'], ['SoloController', 'index']),
        ]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('solo', $tester->getDisplay());
        self::assertStringNotContainsString('routes share the path', $tester->getDisplay());
    }

    public function test_unknown_path_fails(): void
    {
        $tester = $this->run_command('/missing', []);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('not found', $tester->getDisplay());
    }

    /**
     * @param array<string,SymfonyRoute> $routes
     */
    private function run_command(string $path, array $routes): CommandTester
    {
        $collection = new RouteCollection();
        foreach ($routes as $name => $route) {
            $collection->add($name, $route);
        }

        $router = $this->createStub(Router::class);
        $router->method('getRoutes')->willReturn($collection);

        $tester = new CommandTester(new RouteDetailCommand($router));
        $tester->execute(['path' => $path]);

        return $tester;
    }

    private function symfonyRoute(string $path, array $methods, array $controller): SymfonyRoute
    {
        return new SymfonyRoute($path, ['_controller' => $controller], [], [], '', [], $methods);
    }
}
