<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Admin\UI\Routing\SurfaceActionController;
use Flute\Admin\UI\Routing\SurfaceController;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * INERT BY DEFAULT: the endpoints are harmless without registered surfaces —
 * the registry is the allow-list, so any `?_surface=<id>` resolves to null (404)
 * until a package registers its surface. Registering this provider therefore
 * changes nothing about existing pages.
 *
 * BOOTSTRAP REGISTRATION: add to the provider chain in bootstrap/app.php:
 *
 *   ->serviceProvider(\Flute\Admin\UI\Surface\AdminSurfaceServiceProvider::class)
 *
 * Packages contribute by resolving AdminSurfaceRegistry during their boot and
 * calling ->register($theirAdminSurface).
 */
class AdminSurfaceServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            // Shared registry so every package registers into the same instance.
            AdminSurfaceRegistry::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        $router = $container->get(Router::class);

        // Admin screens register only on admin requests; a public page still links to them by name.
        $router->address('admin.players.show', '/admin/players/{player}');
        $router->address('admin.players.user', '/admin/players/user/{user}');
        $router->address('admin.servers.index', '/admin/servers');
        $router->address('admin.servers.deliveries', '/admin/servers/deliveries');
        $router->address('admin.servers.show', '/admin/servers/{id}');
        $router->address('admin.analytics', '/admin/analytics');
        $router->address('admin.diagnostics.scheduler', '/admin/diagnostics/scheduler');
        $router->address('admin.main-settings', '/admin/main-settings');
        $router->address('admin.marketplace', '/admin/marketplace');

        $router->registerAttributeRoutesFromClass(SurfaceController::class);
        $router->registerAttributeRoutesFromClass(SurfaceActionController::class);
        $router->registerAttributeRoutesFromClass(\Flute\Admin\UI\Routing\ChartDataController::class);
        $router->registerAttributeRoutesFromClass(\Flute\Admin\UI\Onboarding\OnboardingController::class);
        $router->registerAttributeRoutesFromClass(\Flute\Core\Platform\Http\ConnectController::class);
    }
}
