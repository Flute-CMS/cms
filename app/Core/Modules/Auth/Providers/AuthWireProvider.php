<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * @deprecated Merged into {@see AuthWireServiceProvider}, which now registers
 */
class AuthWireProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(Container $container): void
    {
    }
}
