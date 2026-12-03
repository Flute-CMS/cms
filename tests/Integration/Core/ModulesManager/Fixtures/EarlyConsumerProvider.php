<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\ModulesManager\Fixtures;

use Flute\Core\Support\ModuleServiceProvider;

final class EarlyConsumerProvider extends ModuleServiceProvider
{
    public static ?string $seen = null;

    public function register(\DI\Container $container): void
    {
    }

    public function boot(\DI\Container $container): void
    {
        self::$seen = $container->get(BootOrderContract::class)->name();
    }
}
