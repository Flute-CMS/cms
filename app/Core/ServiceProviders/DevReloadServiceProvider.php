<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Controllers\DevReloadController;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Dev-only live-reload endpoint (no node toolchain).
 *
 * Registers GET /_dev/reload-stamp WITHOUT the default rate limiter / maintenance
 * gate — the injected client polls it sub-second, which would otherwise trip
 * `throttle` and 503 under maintenance. The route is registered ONLY when
 * is_development() is true, so production never exposes it.
 */
final class DevReloadServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        if (!is_development()) {
            return;
        }

        $router = $container->get(Router::class);

        $router
            ->get('/_dev/reload-stamp', [DevReloadController::class, 'stamp'])
            ->name('dev.reload_stamp')
            ->withoutMiddleware(['maintenance', 'throttle', 'ban.check']);
    }
}
