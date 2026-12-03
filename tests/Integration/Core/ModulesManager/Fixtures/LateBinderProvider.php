<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\ModulesManager\Fixtures;

use Flute\Core\Support\ModuleServiceProvider;

final class LateBinderProvider extends ModuleServiceProvider
{
    public function register(\DI\Container $container): void
    {
        $container->set(BootOrderContract::class, new class implements BootOrderContract {
            public function name(): string
            {
                return 'bound by the later module';
            }
        });
    }

    public function boot(\DI\Container $container): void
    {
    }
}
