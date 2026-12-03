<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Controllers\HeaderItemController;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Services\NavbarService;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Template\BalanceSignal;

class NavbarServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            NavbarService::class => \DI\autowire(),
            'navbar' => \DI\get(NavbarService::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        router()->registerAttributeRoutesFromClass(HeaderItemController::class);
        $container->get('events')->addDeferredListener(ResponseEvent::NAME, [BalanceSignal::class, 'onResponse']);
    }
}
