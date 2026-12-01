<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Privacy\Contracts\JobDispatcherInterface;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\PrivacyService;
use Flute\Core\Queue\QueueService;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Wires the GDPR export/erase feature.
 *
 * Inert by default: not listed in bootstrap/app.php, so it changes no behaviour until added to the provider chain.
 */
final class PrivacyServiceProvider extends AbstractServiceProvider
{
    public function contexts(): array
    {
        return ['always', 'cli'];
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            ExportUserDataJob::class => \DI\autowire(),
            EraseUserDataJob::class => \DI\autowire(),
            // PrivacyService dispatches through the narrow JobDispatcher seam,
            // satisfied by the (final) QueueService.
            JobDispatcherInterface::class => \DI\get(QueueService::class),
            PrivacyService::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
    }
}
