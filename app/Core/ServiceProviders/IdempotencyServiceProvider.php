<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Router\Middlewares\IdempotencyMiddleware;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Wires the Idempotency-Key middleware.
 *
 * Registers the `idempotency` alias. Inert until a route adds it to its middleware list; a no-op without an Idempotency-Key header on an unsafe method.
 */
class IdempotencyServiceProvider extends AbstractServiceProvider
{
    public function boot(\DI\Container $container): void
    {
        $container->get(Router::class)->aliasMiddleware('idempotency', IdempotencyMiddleware::class);
    }
}
