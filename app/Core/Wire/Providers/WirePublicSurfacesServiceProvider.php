<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Providers;

use DI\Container;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Wire\Surfaces\TwoFactorWireSurface;
use Flute\Core\Wire\WireRegistry;

/**
 * Registers the PUBLIC native wire surfaces into the shared {@see WireRegistry}.
 *
 * The 2FA surface is registered on every boot but stays inert unless auth.two_factor.enabled is on.
 *
 * Register it in bootstrap/app.php after WireServiceProvider, so the WireRegistry singleton already exists:
 *
 *   ->serviceProvider(\Flute\Core\Wire\Providers\WirePublicSurfacesServiceProvider::class)
 */
class WirePublicSurfacesServiceProvider extends AbstractServiceProvider
{
    public function boot(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        /** @var WireRegistry $registry */
        $registry = $container->get(WireRegistry::class);

        if ((bool) config('auth.two_factor.enabled', false)) {
            $registry->register($container->get(TwoFactorWireSurface::class));
        }
    }
}
