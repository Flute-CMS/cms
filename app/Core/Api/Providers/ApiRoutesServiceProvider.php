<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Api\Http\Controllers\ActionApiController;
use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\Api\Http\Controllers\ConfigApiController;
use Flute\Core\Api\Http\Controllers\ConnectController;
use Flute\Core\Api\Http\Controllers\DiscoveryController;
use Flute\Core\Api\Http\Controllers\GameLinkAccountController;
use Flute\Core\Api\Http\Controllers\GameLinkController;
use Flute\Core\Api\Http\Controllers\OAuthController;
use Flute\Core\Api\Http\Controllers\OpenApiController;
use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Api\Http\Controllers\SocialAuthApiController;
use Flute\Core\Api\Http\Controllers\TokenApiController;
use Flute\Core\Api\Http\Controllers\WebhookApiController;
use Flute\Core\Platform\Http\PingController;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Registers the versioned REST routes from their #[Route] attributes.
 * Order matters: static routes are registered before the generic `/api/v1/{resource}`, so `/api/v1/config` never resolves as an entity.
 */
class ApiRoutesServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        $router = $container->get(Router::class);

        $router->registerAttributeRoutesFromClass(DiscoveryController::class);
        $router->registerAttributeRoutesFromClass(OpenApiController::class);
        $router->registerAttributeRoutesFromClass(OAuthController::class);
        $router->registerAttributeRoutesFromClass(WebhookApiController::class);
        $router->registerAttributeRoutesFromClass(AuthApiController::class);
        $router->registerAttributeRoutesFromClass(TokenApiController::class);
        $router->registerAttributeRoutesFromClass(SocialAuthApiController::class);
        $router->registerAttributeRoutesFromClass(ConfigApiController::class);
        $router->registerAttributeRoutesFromClass(ConnectController::class);
        $router->registerAttributeRoutesFromClass(GameLinkController::class);
        $router->registerAttributeRoutesFromClass(GameLinkAccountController::class);
        $router->registerAttributeRoutesFromClass(ActionApiController::class);
        $router->registerAttributeRoutesFromClass(ResourceApiController::class);
        $router->registerAttributeRoutesFromClass(PingController::class);
    }
}
