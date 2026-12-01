<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SlugReservationTest extends IntegrationTestCase
{
    public function test_core_list_underscore_and_real_routes_are_reserved(): void
    {
        $app = $this->bootApp('/');
        $registry = new ReservedSlugRegistry($app->get(RouterInterface::class));

        self::assertTrue($registry->isReserved('admin'));
        self::assertTrue($registry->isReserved('STUDIO')); // case-insensitive
        self::assertTrue($registry->isReserved('_profiler')); // _ prefix
        self::assertFalse($registry->isReserved('moya-stranica'));

        $registry->register('shop'); // a module's reservation
        self::assertTrue($registry->isReserved('shop'));
        self::assertTrue($registry->has('SHOP'));
        self::assertSame('shop', $registry->get('Shop'));
        self::assertNull($registry->get('moya-stranica'));
        self::assertContains('shop', $registry->all());
        self::assertContains('admin', $registry->all());

        $registry->reserve('legacy'); // deprecated alias still works
        self::assertTrue($registry->has('legacy'));
    }

    public function test_route_registered_after_boot_is_still_visible(): void
    {
        $app = $this->bootApp('/');
        $router = $app->get(RouterInterface::class);
        $registry = new ReservedSlugRegistry($router);

        self::assertFalse($registry->isReserved('late-module-route'));
        $router->get('/late-module-route', static fn() => null);
        self::assertTrue(
            $registry->isReserved('late-module-route'),
            'резерв опирается на живой реестр роутов, а не на снимок boot-фазы',
        );
    }
}
