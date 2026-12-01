<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Home\Providers;

use Flute\Core\Support\AbstractServiceProvider;

class HomeServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(\DI\Container $container): void
    {
        if (is_installed()) {
            router()->registerAttributeRoutes([cms_path(
                'Home/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Home\\Controllers');
        }
    }
}
