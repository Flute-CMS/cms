<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Tips\Providers;

use Flute\Core\Support\AbstractServiceProvider;

class TipsServiceProvider extends AbstractServiceProvider
{
    public function contexts(): array
    {
        return ['front'];
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(\DI\Container $container): void
    {
        if (is_installed()) {
            router()->registerAttributeRoutes([cms_path(
                'Tips/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Tips\\Controllers');
        }
    }
}
