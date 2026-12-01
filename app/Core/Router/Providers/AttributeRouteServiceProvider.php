<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Controllers\ModuleFileController;
use Flute\Core\Router\AttributeRouteLoader;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\Media\MediaLibraryController;

class AttributeRouteServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            AttributeRouteLoader::class => \DI\factory(static function (Container $container) {
                $router = $container->get(Router::class);

                return new AttributeRouteLoader($router);
            }),
        ]);
    }

    public function boot(Container $container): void
    {
        // Core's own attribute-routed controllers that belong to no feature module.
        // @mago-expect analysis:invalid-method-access,mixed-method-access — DI container returns mixed
        $container->get(Router::class)->registerAttributeRoutesFromClass(MediaLibraryController::class);
        $container->get(Router::class)->registerAttributeRoutesFromClass(ModuleFileController::class);
    }
}
