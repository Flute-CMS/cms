<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use DI\Container;
use Flute\Admin\AdminPackageFactory;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Router;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminPackageRoutesTest extends IntegrationTestCase
{
    public function test_package_routes_are_reused_across_admin_requests(): void
    {
        define('FLUTE_WORKER', true);
        $app = $this->bootApp('/admin/servers');
        $app->get(DatabaseConnection::class)->getOrm();
        $container = $app->getContainer();
        $router = router();
        $scope = new RequestScope();
        $routeFile = tempnam(sys_get_temp_dir(), 'flute-routes-');
        self::assertIsString($routeFile);
        file_put_contents($routeFile, <<<'ROUTES'
            <?php
            $this::$loads++;
            $router->get('/admin/route-probe', static fn(): string => 'probe')->name('admin.route-probe');
            ROUTES);
        $owner = $this->actor('admin.boss');
        $limited = $this->actor('admin');

        try {
            $scope->reset($container);
            user()->setCurrentUser($owner[0], announce: false);
            app(AdminPackageFactory::class)->registerPackage(new RouteProbePackage($routeFile));
            $app->bootRequestProviders();
            $routes = array_keys($router->getRoutes()->all());
            $menu = ProductShell::navigationFor(user()->can(...));
            self::assertTrue($router->hasRoute('/admin/route-probe', 'GET'));
            self::assertSame(1, RouteProbePackage::$loads);

            $router->get('/admin/request-only', static fn(): string => 'request');
            $scope->reset($container);
            self::assertFalse($router->hasRoute('/admin/request-only', 'GET'));
            self::assertFalse($router->hasRoute('/admin/route-probe', 'GET'));

            user()->setCurrentUser($limited[0], announce: false);
            app(AdminPackageFactory::class)->registerPackage(new RouteProbePackage($routeFile));
            $app->bootRequestProviders();
            self::assertSame($routes, array_keys($router->getRoutes()->all()));
            self::assertTrue($router->hasRoute('/admin/route-probe', 'GET'));
            self::assertNotSame($menu, ProductShell::navigationFor(user()->can(...)));
            self::assertSame(403, $router->dispatch(FluteRequest::create('/admin/servers/groups'))->getStatusCode());
            self::assertSame(1, RouteProbePackage::$loads);
            self::assertSame(2, RouteProbePackage::$initializations);

            $other = new Container();
            $otherRouter = new Router($other);
            $other->set(Router::class, $otherRouter);
            $container->set(Router::class, $otherRouter);
            try {
                $factory = new AdminPackageFactory(new EventDispatcher());
                $factory->registerPackage(new RouteProbePackage($routeFile));
                $factory->initializePackages();
                self::assertTrue($otherRouter->hasRoute('/admin/route-probe', 'GET'));
                self::assertSame(2, RouteProbePackage::$loads);
            } finally {
                $container->set(Router::class, $router);
            }
        } finally {
            unlink($routeFile);
            user()->clearCurrentUser();
            foreach ([$owner, $limited] as [$user, $role]) {
                $user->delete();
                $role->delete();
            }
        }
    }

    /** @return array{User, Role} */
    private function actor(string $name): array
    {
        $permission = Permission::query()->where(['name' => $name])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);
        $role = new Role();
        $role->name = 'phpunit_routes_' . bin2hex(random_bytes(6));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = $role->name;
        $user->email = $role->name . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        return [$user, $role];
    }
}

final class RouteProbePackage extends AbstractAdminPackage
{
    public static int $loads = 0;

    public static int $initializations = 0;

    public function __construct(
        private readonly string $routeFile,
    ) {
    }

    public function initialize(): void
    {
        self::$initializations++;
        $this->loadRoutesFromFile(basename($this->routeFile));
    }

    public function getBasePath(): string
    {
        return dirname($this->routeFile);
    }
}
