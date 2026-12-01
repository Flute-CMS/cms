<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Auth\Controllers\AuthController;
use Flute\Core\Modules\Auth\Controllers\PasswordResetController;
use Flute\Core\Modules\Auth\Middlewares\ModalAuthMiddleware;
use Flute\Core\Modules\Auth\Middlewares\RegisterMiddleware;
use Flute\Core\Modules\Auth\Middlewares\StandardAuthMiddleware;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AuthFlowSmokeTest extends IntegrationTestCase
{
    public function test_guest_login_and_register_routes_keep_their_expected_guards(): void
    {
        $routes = $this->bootApp('/login')->get(RouterInterface::class)->getRoutes();

        $login = $this->routeFor($routes, '/login', 'GET');
        self::assertSame([AuthController::class, 'getLogin'], $login->getDefault('_controller'));
        self::assertContains('HEAD', $login->getMethods());
        self::assertSame(['guest', ModalAuthMiddleware::class, 'ban.check:sign-in'], $login->getDefault('_middleware'));

        $register = $this->routeFor($routes, '/register', 'GET');
        self::assertSame([AuthController::class, 'getRegister'], $register->getDefault('_controller'));
        self::assertContains('HEAD', $register->getMethods());
        self::assertSame(
            ['guest', StandardAuthMiddleware::class, RegisterMiddleware::class],
            $register->getDefault('_middleware'),
        );
    }

    public function test_logout_and_verification_routes_do_not_lose_security_boundaries(): void
    {
        $routes = $this->bootApp('/login')->get(RouterInterface::class)->getRoutes();

        $logout = $this->routeFor($routes, '/logout', 'POST');
        self::assertSame([AuthController::class, 'logout'], $logout->getDefault('_controller'));
        self::assertSame(['auth', 'csrf'], $logout->getDefault('_middleware'));

        $confirmation = $this->routeFor($routes, '/confirm/{token}', 'GET');
        self::assertSame([AuthController::class, 'getConfirmation'], $confirmation->getDefault('_controller'));
        self::assertContains('HEAD', $confirmation->getMethods());

        $emailConfirmation = $this->routeFor($routes, '/confirm-email/{token}', 'GET');
        self::assertSame([AuthController::class, 'confirmEmailChange'], $emailConfirmation->getDefault('_controller'));
        self::assertContains('HEAD', $emailConfirmation->getMethods());
    }

    public function test_password_reset_routes_follow_the_runtime_configuration(): void
    {
        $app = $this->bootApp('/login');
        $routes = $app->get(RouterInterface::class)->getRoutes();

        if (config('auth.reset_password')) {
            $forgot = $this->routeFor($routes, '/forgot-password', 'GET');
            self::assertSame([PasswordResetController::class, 'getReset'], $forgot->getDefault('_controller'));
            self::assertContains('guest', $forgot->getDefault('_middleware'));

            $reset = $this->routeFor($routes, '/reset/{token}', 'GET');
            self::assertSame([PasswordResetController::class, 'getResetWithToken'], $reset->getDefault('_controller'));
            self::assertContains('guest', $reset->getDefault('_middleware'));

            return;
        }

        self::assertNull($this->findRoute($routes, '/forgot-password', 'GET'));
        self::assertNull($this->findRoute($routes, '/reset/{token}', 'GET'));
    }

    private function routeFor(\Symfony\Component\Routing\RouteCollection $routes, string $path, string $method): Route
    {
        $route = $this->findRoute($routes, $path, $method);

        self::assertNotNull($route, "{$method} {$path} route is missing.");

        return $route;
    }

    private function findRoute(\Symfony\Component\Routing\RouteCollection $routes, string $path, string $method): ?Route
    {
        foreach ($routes->all() as $route) {
            if ($route->getPath() === $path && in_array($method, $route->getMethods(), true)) {
                return $route;
            }
        }

        return null;
    }
}
