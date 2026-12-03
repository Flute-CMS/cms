<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Studio\Checks\SitePaths;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class PageRouteReservationTest extends FluteTestCase
{
    public function test_a_page_may_sit_on_a_routed_address_but_not_on_a_reserved_one_no_route_answers(): void
    {
        $routes = new RouteCollection();
        $routes->add('login', ( new Route('/login') )->setMethods(['GET']));
        $routes->add('profile', ( new Route('/profile/{id}') )->setMethods(['GET']));
        $routes->add('logout', ( new Route('/logout') )->setMethods(['POST']));
        $routes->add('admin', ( new Route('/admin/{any}') )->setMethods(['GET']));
        $routes->add(SitePaths::FALLBACK, ( new Route('/{slug}') )->setMethods(['GET']));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRoutes')->willReturn($routes);
        $reserved = new ReservedSlugRegistry($router);
        $reserved->register('example');
        $pages = new AdminPagesService($reserved, $router);

        foreach (['/', '/servers', '/servers/top', '/administration', '/apidocs', '/login', '/profile/7'] as $route) {
            self::assertFalse($pages->isSystemRoute($route), $route);
        }

        foreach ([
            '/admin',
            '/admin/pages',
            '/api',
            '/api/v1/x',
            '/search',
            '/logout',
            '/_debug',
            '/example',
            '//admin',
            '//api/v1/x',
            ' //admin/pages',
        ] as $route) {
            self::assertTrue($pages->isSystemRoute($route), $route);
        }
    }

    public function test_an_address_is_stored_with_one_leading_slash_and_no_repeated_ones(): void
    {
        self::assertSame('/admin', AdminPagesService::normalizeRoute(' //admin '));
        self::assertSame('/rules/top', AdminPagesService::normalizeRoute('rules//top'));
        self::assertSame('', AdminPagesService::normalizeRoute('  '));
    }
}
