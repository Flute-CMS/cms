<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Events\RoutingFinishedEvent;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\FluteEventDispatcher;
use Flute\Core\Template\ScopedStyles;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

class EventsServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            FluteEventDispatcher::class => \DI\autowire(),
            EventDispatcher::class => \DI\get(FluteEventDispatcher::class),
            EventDispatcherInterface::class => \DI\get(FluteEventDispatcher::class),
            \Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class => \DI\get(FluteEventDispatcher::class),
            'events' => \DI\get(FluteEventDispatcher::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (!is_cli()) {
            $container->get('events')->addListener(RoutingFinishedEvent::NAME, [
                RedirectsListener::class,
                'onRoutingFinished',
            ]);
            $container->get('events')->addListener(ResponseEvent::NAME, [ScopedStyles::class, 'onResponse']);
            // Last: the ETag and its 304 must see the final body and headers (toasts, cookies, a preview's no-store).
            $container->get('events')->addListener(
                ResponseEvent::NAME,
                [HeadersListener::class, 'onRouteResponse'],
                -100,
            );
            $container->get('events')->addListener(ResponseEvent::NAME, [
                \Flute\Core\Listeners\RequestTimingListener::class,
                'onRouteResponse',
            ]);
        }
    }
}
