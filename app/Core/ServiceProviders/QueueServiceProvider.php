<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Queue\QueueService;
use Flute\Core\Support\AbstractServiceProvider;

final class QueueServiceProvider extends AbstractServiceProvider
{
    public function contexts(): array
    {
        return ['always', 'cli'];
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            DatabaseInterface::class => \DI\factory(
                static fn(DatabaseManager $manager) => $manager->database('default'),
            ),
            DatabaseQueue::class => \DI\autowire(),
            QueueService::class => \DI\autowire(),
            OutboxService::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
    }
}
