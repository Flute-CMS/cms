<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Services\LoggerService;
use Flute\Core\Support\AbstractServiceProvider;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class LoggerServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            LoggerService::class => \DI\factory(
                static fn(ContainerInterface $container) => new LoggerService(
                    $container->get('logging.loggers'),
                    filter_var(config('app.debug'), FILTER_VALIDATE_BOOLEAN) || is_development(),
                ),
            ),
            'logger' => \DI\factory(static fn($container) => $container->get(LoggerService::class)->getLogger('flute')),
            LoggerInterface::class => \DI\get('logger'),
        ]);
    }

    public function boot(Container $container): void
    {
        $container->get(LoggerService::class)->setupCron();
    }
}
