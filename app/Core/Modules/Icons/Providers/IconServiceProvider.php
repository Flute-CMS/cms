<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Providers;

use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Modules\Icons\Controllers\IconController;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

class IconServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(\DI\Container $container): void
    {
        // Registered unconditionally rather than only on /admin: route registration is
        // request-independent, and doing it per request would stack duplicate routes in
        // a worker while doing it once behind a path check would hide them for good.
        if (is_installed()) {
            $router = $container->get(Router::class);
            $router->registerAttributeRoutesFromClass(IconController::class);
        }
    }
}
