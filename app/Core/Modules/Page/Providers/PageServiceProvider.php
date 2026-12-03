<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Modules\Page\Services\PageManager;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Support\AbstractServiceProvider;

class PageServiceProvider extends AbstractServiceProvider
{
    /**
     * @param ContainerBuilder $containerBuilder The container builder.
     */
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            PageManager::class => \DI\autowire(),
            WidgetManager::class => \DI\autowire(),
            'widgets' => \DI\get(WidgetManager::class),
        ]);
    }

    /**
     * @param Container $container The DI container.
     */
    public function boot(Container $container): void
    {
        if (is_installed()) {
            router()->registerAttributeRoutes([cms_path(
                'Page/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Page\\Controllers');

            /** @var WidgetManager $widgetManager */
            $widgetManager = $container->get(WidgetManager::class);
            $widgetManager->registerDefaultWidgets();

            $container->get(PageManager::class);

            template()->addGlobal('widgets', $widgetManager);
        }
    }
}
