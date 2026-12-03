<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\Route;
use Flute\Tests\Support\FluteTestCase;

final class RouteTest extends FluteTestCase
{
    public function test_get_routes_also_accept_head_requests(): void
    {
        $route = new Route(['GET'], '/profile/{id}', static fn() => null);

        self::assertSame(['GET', 'HEAD'], $route->getSymfonyRoute()->getMethods());
    }

    public function test_route_mutators_keep_symfony_route_in_sync(): void
    {
        $route = new Route(['POST'], '/users/{id}', static fn() => null);

        $route
            ->name('admin.users.update')
            ->where('id', '\d+')
            ->defaults('section', 'users')
            ->middleware(['auth', 'can:admin']);

        $symfonyRoute = $route->getSymfonyRoute();

        self::assertSame('admin.users.update', $symfonyRoute->getDefault('_route'));
        self::assertSame(['auth', 'can:admin'], $symfonyRoute->getDefault('_middleware'));
        self::assertSame('\d+', $symfonyRoute->getRequirement('id'));
        self::assertSame('users', $symfonyRoute->getDefault('section'));
    }

    public function test_a_route_rebuilt_from_its_symfony_route_keeps_its_own_defaults(): void
    {
        $symfony = new \Symfony\Component\Routing\Route('/wire', [
            '_controller' => 'x',
            '_route' => 'wire.action',
            '_middleware' => ['web'],
            '_named_actions' => true,
        ]);
        $route = new Route([], '', 'x');
        $route->setSymfonyRoute($symfony);

        $this->assertSame(['_named_actions' => true], $route->getDefaults());
    }

    public function test_group_prefix_middleware_and_exclusions_are_normalized(): void
    {
        $route = new Route(['GET'], '/settings', static fn() => null);

        $route->setGroupAttributes([
            'prefix' => '/admin/',
            'middleware' => ['auth', 'admin'],
        ]);
        $route->middleware('auth');
        $route->withoutMiddleware(['csrf', 'rate-limit']);

        self::assertSame('/admin/settings', $route->getUri());
        self::assertSame('/admin/settings', $route->getSymfonyRoute()->getPath());
        self::assertSame(['auth', 'admin'], $route->getMiddleware());
        self::assertSame(['csrf', 'rate-limit'], $route->getExcludedMiddleware());
    }

    public function test_after_modify_callback_is_called_for_public_contract_changes(): void
    {
        $route = new Route(['GET'], '/users', static fn() => null);
        $changes = 0;

        $route->setAfterModifyCallback(static function () use (&$changes): void {
            $changes++;
        });

        $route->name('users.index');
        $route->where('id', '\d+');
        $route->defaults('locale', 'en');
        $route->middleware('auth');
        $route->withoutMiddleware('csrf');

        self::assertSame(5, $changes);
    }
}
