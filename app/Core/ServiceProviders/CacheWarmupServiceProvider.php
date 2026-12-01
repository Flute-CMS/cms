<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Services\CacheWarmupService;
use Flute\Core\Support\AbstractServiceProvider;

class CacheWarmupServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            CacheWarmupService::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        $container->get(CacheWarmupService::class)->setupCron($container->get(TaskScheduler::class));
    }
}
