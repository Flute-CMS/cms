<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Core\Journal\JournalFeed;
use Flute\Core\Journal\Sources\AuditLogJournalSource;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Wires the admin Journal: binds the feed and registers `audit` (the default source). Crashes and raw logs stay out: they have their own screens.
 */
class JournalServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            JournalFeed::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $registry = $container->get(SurfaceRegistry::class);
        // Admin actions open the journal; the feeds of modules stand after them.
        $registry->add(SurfaceKeys::ADMIN_JOURNAL, AuditLogJournalSource::class, -100);
    }
}
