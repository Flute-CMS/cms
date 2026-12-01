<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Wire\WireRegistry;

/**
 * Registers the top-up wire surface into {@see WireRegistry}. Must boot after WireServiceProvider.
 */
class PaymentWireServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            PaymentAmountResolver::class => \DI\autowire(),
            PurchaseAction::class => \DI\autowire(),
            ValidatePromoAction::class => \DI\autowire(),
            RecalcAction::class => \DI\autowire(),
            ResolveRecipientAction::class => \DI\autowire(),
            PaymentWireSurface::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        if (function_exists('is_installed') && !is_installed()) {
            return;
        }

        /** @var WireRegistry $registry */
        $registry = $container->get(WireRegistry::class);

        $registry->lazy(PaymentWireSurface::ID, PaymentWireSurface::class);
    }
}
