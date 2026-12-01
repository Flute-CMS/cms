<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Auth\Middlewares\IsAuthenticatedMiddleware;
use Flute\Core\Modules\Auth\Middlewares\IsGuestMiddleware;
use Flute\Core\Modules\Page\Middlewares\PagePermissionsMiddleware;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Router\Middlewares\CanMiddleware;
use Flute\Core\Router\Middlewares\CsrfMiddleware;
use Flute\Core\Router\Middlewares\HtmxMiddleware;
use Flute\Core\Router\Middlewares\MaintenanceMiddleware;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Router\Middlewares\SiteModeMiddleware;
use Flute\Core\Router\Middlewares\TokenMiddleware;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RouterRegistrationTest extends IntegrationTestCase
{
    public function test_core_routes_are_registered_with_expected_methods_and_controllers(): void
    {
        $router = $this->bootApp()->get(RouterInterface::class);
        $routes = $router->getRoutes();

        self::assertGreaterThan(0, $routes->count());

        $offline = $routes->get('pages.offline');
        self::assertNotNull($offline, 'pages.offline route is missing.');
        self::assertSame('/offline', $offline->getPath());
        self::assertContains('GET', $offline->getMethods());
        self::assertContains('HEAD', $offline->getMethods());
        self::assertSame(
            [\Flute\Core\Modules\Page\Controllers\PageController::class, 'offline'],
            $offline->getDefault('_controller'),
        );
    }

    public function test_middleware_aliases_and_groups_point_to_real_middleware_classes(): void
    {
        $router = $this->bootApp()->get(RouterInterface::class);
        $reflection = new ReflectionClass($router);

        $aliasesProperty = $reflection->getProperty('middlewareAliases');
        $aliasesProperty->setAccessible(true);
        $aliases = $aliasesProperty->getValue($router);

        self::assertSame(
            [
                'can' => CanMiddleware::class,
                'can.any' => \Flute\Core\Router\Middlewares\CanAnyMiddleware::class,
                'csrf' => CsrfMiddleware::class,
                'auth' => IsAuthenticatedMiddleware::class,
                'elevated' => \Flute\Core\Auth\Middleware\ElevatedMiddleware::class,
                'htmx' => HtmxMiddleware::class,
                'htmx.shell' => \Flute\Core\Router\Middlewares\HtmxShellMiddleware::class,
                'prefetch.readonly' => \Flute\Core\Router\Middlewares\PrefetchReadOnlyMiddleware::class,
                'guest' => IsGuestMiddleware::class,
                'request.id' => RequestIdMiddleware::class,
                'throttle' => RateLimiterMiddleware::class,
                'token' => TokenMiddleware::class,
                'scope' => \Flute\Core\Api\Http\Middleware\ScopeMiddleware::class,
                'idempotency' => \Flute\Core\Router\Middlewares\IdempotencyMiddleware::class,
                'api.auth' => \Flute\Core\Api\Http\Middleware\AuthTokenMiddleware::class,
                'link' => \Flute\Core\Api\Http\Middleware\LinkServerMiddleware::class,
                'link.sign' => \Flute\Core\Api\Http\Middleware\LinkSignedResponseMiddleware::class,
                'ban.check' => BanCheckMiddleware::class,
                'maintenance' => MaintenanceMiddleware::class,
                'page.permissions' => PagePermissionsMiddleware::class,
                'site_mode' => SiteModeMiddleware::class,
            ],
            $aliases,
        );

        foreach ($aliases as $alias => $class) {
            self::assertTrue(class_exists($class), "Middleware alias {$alias} points to missing {$class}.");
        }

        $groupsProperty = $reflection->getProperty('middlewareGroups');
        $groupsProperty->setAccessible(true);
        $groups = $groupsProperty->getValue($router);

        self::assertSame(['csrf', 'throttle'], $groups['web'] ?? null);
        self::assertSame(['throttle', 'ban.check'], $groups['api'] ?? null);
        self::assertSame(
            ['request.id', 'htmx.shell', 'prefetch.readonly', 'maintenance', 'throttle', 'ban.check'],
            $groups['default'] ?? null,
        );
    }
}
