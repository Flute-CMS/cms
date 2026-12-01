<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Router\ActiveRouter\ActiveRouter;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

class RouterServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            RouteCollection::class => \DI\create(),

            RequestContext::class => \DI\autowire(),

            UrlMatcher::class => \DI\factory(
                static fn(Container $c) => new UrlMatcher(
                    $c->get(RouteCollection::class),
                    ( new RequestContext() )->fromRequest($c->get(FluteRequest::class)),
                ),
            ),

            UrlGenerator::class => \DI\factory(
                static fn(Container $c) => new UrlGenerator(
                    $c->get(RouteCollection::class),
                    ( new RequestContext() )->fromRequest($c->get(FluteRequest::class)),
                ),
            ),

            \Symfony\Contracts\Cache\CacheInterface::class => \DI\factory(
                static fn(Container $c) => $c->get(\Flute\Core\Cache\Contracts\CacheInterface::class)->getAdapter(),
            ),

            RateLimiterFactory::class => \DI\factory(static function (Container $c) {
                $storage = new CacheStorage($c->get(\Symfony\Contracts\Cache\CacheInterface::class));

                $cfg = config('rate_limit', [
                    'policy' => 'fixed_window',
                    'limit' => 60,
                    'interval' => '1 minute',
                ]);
                $config = [
                    'id' => 'global',
                    'policy' => $cfg['policy'],
                    'limit' => $cfg['limit'],
                    'interval' => $cfg['interval'],
                ];

                return new RateLimiterFactory($config, $storage);
            }),

            // PHP-DI autowiring skips optional constructor parameters, so the
            // nullable `$cache` stayed null and every route-level limit
            // (`throttle:ip,30,60`) ran on per-request in-memory storage —
            // i.e. never tripped. Wire the shared cache explicitly.
            RateLimiterMiddleware::class => \DI\autowire()->constructorParameter(
                'cache',
                \DI\get(\Symfony\Contracts\Cache\CacheInterface::class),
            ),

            Router::class => \DI\autowire(),

            RouterInterface::class => \DI\get(Router::class),

            'router' => \DI\get(Router::class),

            ActiveRouter::class => \DI\autowire(),

            'active_router' => \DI\get(ActiveRouter::class),
        ]);
    }

    public function boot(Container $container): void
    {
    }
}
