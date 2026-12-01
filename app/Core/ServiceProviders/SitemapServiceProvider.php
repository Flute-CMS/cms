<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Controllers\ManifestController;
use Flute\Core\Controllers\SitemapController;
use Flute\Core\Events\SettingsSavedEvent;
use Flute\Core\Router\Router;
use Flute\Core\Seo\AppIcons;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Core\Sitemap\SitemapService;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Sitemap, robots and web app manifest routes, and the app icons made on a settings save. Inert until the provider is listed in bootstrap/app.php.
 *
 * Modules contribute URLs by resolving SitemapProviderRegistry during their boot
 * and calling ->register($theirSitemapProvider).
 */
class SitemapServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SitemapProviderRegistry::class => \DI\autowire(),
            SitemapService::class => \DI\factory(
                static fn(Container $c): SitemapService => new SitemapService(
                    $c->get(SitemapProviderRegistry::class),
                    (string) config('app.url'),
                    (array) config('sitemap'),
                ),
            ),
        ]);
    }

    public function boot(Container $container): void
    {
        events()->addListener(SettingsSavedEvent::NAME, [AppIcons::class, 'onSettingsSaved']);

        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        $router = $container->get(Router::class);
        $router->registerAttributeRoutesFromClass(SitemapController::class);
        $router->registerAttributeRoutesFromClass(ManifestController::class);
    }
}
