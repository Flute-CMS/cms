<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Admin\AdminPanel;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Modules\GlobalSearch\Admin\Package\SearchAdminPackage;
use Flute\Core\Modules\GlobalSearch\SearchProviders\NavigationSearchProvider;
use Flute\Core\Modules\GlobalSearch\SearchProviders\PagesSearchProvider;
use Flute\Core\Modules\GlobalSearch\SearchProviders\PlayersSearchProvider;
use Flute\Core\Modules\GlobalSearch\SearchProviders\UsersSearchProvider;
use Flute\Core\Modules\GlobalSearch\Services\SearchRegistry;
use Flute\Core\Modules\GlobalSearch\Services\SearchService;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateAssets;
use Throwable;

class GlobalSearchServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $legacyPrefix = implode('\\', ['Flute', 'Modules', 'Search', 'Services']) . '\\';

        $containerBuilder->addDefinitions([
            SearchRegistry::class => \DI\autowire(),
            SearchService::class => \DI\autowire(),

            $legacyPrefix . 'SearchRegistry' => \DI\get(SearchRegistry::class),
            $legacyPrefix . 'SearchService' => \DI\get(SearchService::class),
        ]);
    }

    public function boot(Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        $basePath = dirname(__DIR__);

        $registry = $container->get(SearchRegistry::class);
        $registry->register(new UsersSearchProvider());
        $registry->register(new PlayersSearchProvider());
        $registry->register(new PagesSearchProvider());
        $registry->register(new NavigationSearchProvider());

        /** @var RouterInterface $router */
        $router = $container->get(RouterInterface::class);
        $router->registerAttributeRoutes(
            [$basePath . '/Controllers'],
            'Flute\\Core\\Modules\\GlobalSearch\\Controllers',
        );

        $this->addNamespace('global-search', $basePath . '/Resources/views');
        $this->loadModuleTranslations($basePath . '/Resources/lang');

        // The sheet folds into the theme master at boot so the warmed bundle's cache key equals what a
        // front page reads; the trigger markup itself stays per request under `available()`.
        $searchScss = $basePath . '/Resources/assets/scss/main.scss';
        if (filter_var(config('search.enabled', true), FILTER_VALIDATE_BOOLEAN) && is_file($searchScss)) {
            $assets = app(TemplateAssets::class);
            $assets->addScssFile($searchScss, 'main');
            $assets->addImportPath(dirname($searchScss), 'main');
        }
    }

    /**
     * The search trigger goes into a different navbar section for guests than for
     * logged-in users, so the choice belongs to the request rather than to boot.
     */
    public function bootRequest(Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        // Both ask who is looking and at which address: a worker's boot() has neither.
        $this->ensureSearchPermission();
        $this->registerAdminPackage($container);

        if (!$this->isFrontendHtmlRequest()) {
            return;
        }

        if (!self::available()) {
            return;
        }

        $isLoggedIn = user()->isLoggedIn();

        /** @var Template $template */
        $template = $container->get(Template::class);

        if ($isLoggedIn) {
            $template->prependTemplateToSection('navbar-actions', 'global-search::search-trigger');
        } else {
            $template->prependTemplateToSection('navbar-actions-guest', 'global-search::search-trigger');
        }

        $template->prependTemplateToSection('footer', 'global-search::search-modal');
    }

    /** Whether this visitor gets search: the trigger, the modal and the shell's search block follow it. */
    public static function available(): bool
    {
        return (
            filter_var(config('search.enabled', true), FILTER_VALIDATE_BOOLEAN)
            && (
                !filter_var(config('search.only_authenticated', true), FILTER_VALIDATE_BOOLEAN) || user()->isLoggedIn()
            )
        );
    }

    private function loadModuleTranslations(string $directory): void
    {
        try {
            $translation = call_user_func('translation');
            if (is_object($translation) && method_exists($translation, 'loadTranslationsFromDirectory')) {
                $translation->loadTranslationsFromDirectory($directory);
            }
        } catch (Throwable $e) {
            logs()->warning('GlobalSearch: failed to load translations: ' . $e->getMessage());
        }
    }

    private function ensureSearchPermission(): void
    {
        if (is_cli() || !is_admin_path()) {
            return;
        }

        if (cache()->get('global_search.permission_ready') === true) {
            return;
        }

        try {
            $permission = Permission::findOne(['name' => 'admin.search']);

            if (!$permission) {
                $permission = new Permission();
                $permission->name = 'admin.search';
                $permission->desc = 'search_module.admin.menu';
                $permission->save();
            }

            cache()->set('global_search.permission_ready', true, 3600);
        } catch (Throwable $e) {
            logs()->warning('GlobalSearch: failed to ensure permission: ' . $e->getMessage());
        }
    }

    private function registerAdminPackage(Container $container): void
    {
        if (!is_admin_path() || !user()->can('admin')) {
            return;
        }

        try {
            $container->get(AdminPanel::class)->registerPackage(new SearchAdminPackage());
        } catch (Throwable $e) {
            if (is_debug()) {
                throw $e;
            }

            logs()->error('GlobalSearch: failed to register admin package: ' . $e->getMessage());
        }
    }

    private function isFrontendHtmlRequest(): bool
    {
        if (is_cli() || is_admin_path()) {
            return false;
        }

        $request = request();
        $path = '/' . ltrim($request->getPathInfo(), '/');

        if (
            $path === '/api'
            || str_starts_with($path, '/api/')
            || $request->headers->has('HX-Request')
            || $request->isXmlHttpRequest()
            || $request->isPrefetch()
        ) {
            return false;
        }

        $accept = (string) $request->headers->get('Accept', '');

        return $accept === '' || str_contains($accept, 'text/html') || str_contains($accept, '*/*');
    }
}
