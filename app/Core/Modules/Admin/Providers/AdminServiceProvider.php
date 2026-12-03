<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Admin\Providers;

use Flute\Admin\AdminPackageFactory;
use Flute\Admin\AdminPanel;
use Flute\Admin\UI\Home\HomeProviderRegistry;
use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Onboarding\AnnouncementRegistry;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Support\AbstractServiceProvider;

class AdminServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function contexts(): array
    {
        return ['admin', 'cli'];
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            AdminPanel::class => \DI\autowire(),
            AdminPackageFactory::class => \DI\autowire(),
            HomeProviderRegistry::class => \DI\factory([HomeProviderRegistry::class, 'withCore']),
            // Home setup checklist: core steps; modules register() theirs on this instance.
            SetupChecklist::class => \DI\factory([SetupChecklist::class, 'withCore']),
            // Welcome / what's new / page intros: core ones; modules register() theirs on this instance.
            AnnouncementRegistry::class => \DI\factory([AnnouncementRegistry::class, 'withCore']),
        ]);

        // Registered in register(), not the late admin-only initialize(): providers build routes with the macro in boot().
        AdminPanel::addPageRouterMacro();
    }

    /**
     * Per request: the answer depends on the path and the caller's admin permission, so it cannot be decided at boot.
     */
    public function bootRequest(\DI\Container $container): void
    {
        if (!is_installed() || !is_admin_path() || !user()->can('admin')) {
            return;
        }

        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            // The template outlives the request and was built for the public site.
            template()->useLiveEndpoint(true);
            template()->setYoyoRoute();
        }

        $container->get(AdminPanel::class)->initialize();
    }
}
