<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Wire\Controllers\WireActionController;
use Flute\Core\Wire\Controllers\WireFragmentController;
use Flute\Core\Wire\WireRegistry;

/**
 * Wires the public native wire: binds the WireRegistry singleton and the two public endpoints.
 *
 *   POST /wire  (web middleware: csrf + throttle)  -> action dispatch
 *   GET  /wire                                       -> fragment render
 *
 * Always on: each public surface registers into the WireRegistry at its own boot.
 *
 * Activation (do not edit bootstrap/app.php from code): add this line to its provider chain:
 *
 *   ->serviceProvider(\Flute\Core\Wire\Providers\WireServiceProvider::class)
 *
 * Modules / pages contribute by resolving WireRegistry during their own boot
 * and calling ->register($theirWireSurface).
 */
class WireServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            // Shared registry so every page registers into the same instance.
            WireRegistry::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        $router = $container->get(Router::class);
        $router->registerAttributeRoutesFromClass(WireActionController::class);
        $router->registerAttributeRoutesFromClass(WireFragmentController::class);
    }
}
