<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Modules\Auth\Wire\LoginWireSurface;
use Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface;
use Flute\Core\Modules\Auth\Wire\PasswordResetSurface;
use Flute\Core\Modules\Auth\Wire\PasswordResetTokenSurface;
use Flute\Core\Modules\Auth\Wire\RegisterSurface;
use Flute\Core\Modules\Auth\Wire\SocialSupplementSurface;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Wire\WireRegistry;

/**
 * Registers every Auth wire surface into {@see WireRegistry}: login, register, social-supplement and password-reset. Must boot after WireServiceProvider.
 */
class AuthWireServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            PasswordResetSurface::class => \DI\autowire(),
            PasswordResetTokenSurface::class => \DI\autowire(),
            OwnerRecoverySurface::class => \DI\autowire(),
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

        // Unconditional: public auth UIs hit these surfaces; missing registry → 404 on /wire.
        $registry->lazy(LoginWireSurface::ID, LoginWireSurface::class);
        $registry->lazy(RegisterSurface::ID, RegisterSurface::class);
        $registry->lazy(SocialSupplementSurface::ID, SocialSupplementSurface::class);

        $registry->lazy(PasswordResetSurface::ID, PasswordResetSurface::class)->lazy(
            PasswordResetTokenSurface::ID,
            PasswordResetTokenSurface::class,
        );
        $registry->lazy(OwnerRecoverySurface::ID, OwnerRecoverySurface::class);
    }
}
