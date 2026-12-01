<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Providers;

use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Modules\Installer\Services\InstallerPage;
use Flute\Core\Modules\Installer\Services\SystemConfiguration;
use Flute\Core\Modules\Installer\Services\SystemRequirements;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Throwable;

class InstallerServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            InstallerConfig::class => \DI\autowire(),
            SystemRequirements::class => \DI\autowire(),
        ]);
    }

    /**
     * Entirely request-scoped: it inspects the path and may redirect, so it cannot be
     * decided once for a process that goes on to serve unrelated requests.
     */
    public function bootRequest(\DI\Container $container): void
    {
        if (!is_installed() && !is_cli()) {
            $currentPath = request()->getPathInfo();
            if (
                !str_starts_with($currentPath, '/install')
                && !str_starts_with($currentPath, '/live')
                // A container is alive before the wizard has run; a redirect would read as a failed probe.
                && $currentPath !== '/health/live'
            ) {
                response()->redirect('/install')->send();
                exit();
            }

            try {
                $container->get(\Flute\Core\Database\DatabaseConnection::class);
            } catch (Throwable $e) {
                logs('installer')->warning('Installer boot: database not ready yet: ' . $e->getMessage());
            }

            $template = template();

            $this->registerRoutes();

            $template->addNamespace('installer', path('app/Core/Modules/Installer/Resources/views'));

            // The kit boots only on an installed site; the wizard borrows its animated logo.
            $template->addNamespace(UIKitServiceProvider::VIEW_NAMESPACE, path('app/Core/UI/Resources/views'));
            UIKitServiceProvider::registerCoreComponents($template->getBlade(), [
                'flute-logo' => 'ui::components.flute-logo',
            ]);
            $template->getTemplateAssets()->addImportPath(path('app/Core/Modules/Installer/Resources/assets/sass'));

            ( new SystemConfiguration() )->initSystem();

            // The wizard's own language, so an error inside it speaks the same one.
            app()->setLang($container->get(InstallerPage::class)->language());
        }
    }

    protected function registerRoutes(): void
    {
        router()->registerAttributeRoutes(
            [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
            'Flute\Core\Modules\Installer\Controllers',
        );
    }
}
