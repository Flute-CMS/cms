<?php

declare(strict_types = 1);

namespace Flute\Admin;

use Flute\Admin\Contracts\AdminPackageInterface;
use Flute\Admin\Support\ScreenDownload;
use Flute\Core\Http\CspNonce;
use Flute\Core\Router\Router;
use Flute\Core\Template\TemplateCompiler;
use Flute\Core\Traits\MacroableTrait;
use Illuminate\View\Compilers\BladeCompiler;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Manages the registration and initialization of admin packages.
 */
class AdminPanel
{
    use MacroableTrait;

    protected AdminPackageFactory $packageFactory;

    protected bool $initialized = false;

    protected ?array $componentsCache = null;

    private const VIEWS = 'app/Core/Modules/Admin/Resources/views';

    /**
     * @param AdminPackageFactory $packageFactory The factory responsible for managing admin packages.
     */
    public function __construct(AdminPackageFactory $packageFactory)
    {
        $this->packageFactory = $packageFactory;
    }

    /**
     * Delegates the registration to the AdminPackageFactory.
     *
     * @param AdminPackageInterface $package The admin package to register.
     */
    public function registerPackage(AdminPackageInterface $package): void
    {
        $this->packageFactory->registerPackage($package);
    }

    /**
     * Loads and initializes all admin packages from the specified directory.
     */
    public function initialize(): void
    {
        if ($this->initialized || !user()->can('admin')) {
            return;
        }

        $this->initialized = true;

        template()->addNamespace('admin', path(self::VIEWS));

        $this->addRouterMacro();

        if (is_admin_path()) {
            $compiler = template()->getBlade()->compiler();
            if ($compiler instanceof \Flute\Core\Template\TemplateCompiler) {
                $compiler->rememberPublicTable();
            }

            $this->packageFactory->loadPackagesFromDirectory();
            $this->packageFactory->initializePackages();

            $this->recompileTranslations();

            template()
                ->getTemplateAssets()
                ->addImportPath(path('app/Core/Modules/Admin/Resources/assets/sass'), 'admin');

            $this->loadComponents();

            if ($compiler instanceof \Flute\Core\Template\TemplateCompiler) {
                $compiler->rememberAdminTable();
            }
        }
    }

    public function addRouterMacro(): void
    {
        if (!Router::hasMacro('screen')) {
            Router::macro('screen', static function ($url, $screen) {
                $screenString = sha1($screen);

                template()->registerComponent($screenString, $screen);

                router()->any($url, static function () use ($screenString) {
                    $url = request()->getPathInfo();

                    if (in_array(request()->input('export'), ['csv', 'excel'], true)) {
                        try {
                            template()->getYoyo()->mount($screenString, ['slug' => $url])->render();
                        } catch (ScreenDownload $download) {
                            return $download->response;
                        }
                    }

                    if (
                        request()->htmx()->isHtmxRequest()
                        && !request()->htmx()->isBoosted()
                        && request()->input('yoyo-id')
                    ) {
                        try {
                            return response()->make(template()->getYoyo()->update());
                        } catch (Throwable $e) {
                            if (is_debug()) {
                                throw $e;
                            }

                            if ($e instanceof HttpExceptionInterface) {
                                return response()->error($e->getStatusCode(), $e->getMessage());
                            }

                            logs()->error($e);

                            return response()->error(500, __('def.internal_server_error'));
                        }
                    }

                    // Boosted htmx nav (no yoyo-id): bare screen fragment so the
                    // shell swaps #screen-container in place, no chrome.
                    if (request()->htmx()->isHtmxRequest()) {
                        try {
                            $mounted = template()->getYoyo()->mount($screenString, ['slug' => $url])->render();
                        } catch (Throwable $e) {
                            if (is_debug()) {
                                throw $e;
                            }

                            if ($e instanceof HttpExceptionInterface) {
                                return response()->error($e->getStatusCode(), $e->getMessage());
                            }

                            logs()->error($e);

                            return response()->error(500, __('def.internal_server_error'));
                        }

                        return response()->make(
                            '<script'
                            . CspNonce::attribute()
                            . '>if(window.Yoyo){Yoyo.url='
                            . json_encode((string) url($url))
                            . ';}</script>'
                            . $mounted,
                        );
                    }

                    // Full navigation hosts the legacy Yoyo screen in the Product Shell; it renders inside the shell pass so its @push stacks.
                    try {
                        return response()->view('admin::ui.shell-chrome', [
                            'schemaHtml' => '',
                            'title' => null,
                            'legacyScreen' => true,
                            'legacyScreenId' => $screenString,
                            'legacyScreenSlug' => $url,
                        ]);
                    } catch (Throwable $e) {
                        // Blade wraps the screen's 403 in a ViewException at every view it bubbles through.
                        for ($inner = $e; $inner !== null; $inner = $inner->getPrevious()) {
                            if ($inner instanceof HttpExceptionInterface) {
                                return response()->error($inner->getStatusCode(), $inner->getMessage());
                            }
                        }

                        throw $e;
                    }
                })->middleware(['can:admin', 'csrf']);
            });
        }

        self::addPageRouterMacro();
    }

    /**
     * Routes a page: POST ?_action mutates, GET ?_fragment swaps a target, GET renders; a GET carrying ?_action is refused with 405,
     * since CSRF middleware does not cover GET.
     */
    public static function addPageRouterMacro(): void
    {
        if (Router::hasMacro('page')) {
            return;
        }

        Router::macro('page', static fn($url, $pageClass) => router()
            ->any($url, static function () use ($pageClass) {
                $request = request();
                $page = app($pageClass);
                $context = \Flute\Admin\UI\Support\AdminUI::context();

                $action = $request->input('_action');
                $fragment = $request->input('_fragment');
                $isPost = $request->getMethod() === 'POST';

                if (!empty($action) && !$isPost) {
                    return response()->error(405, __('def.unknown_error'));
                }

                if ($isPost && !empty($action)) {
                    return app(\Flute\Admin\UI\Routing\ActionController::class)->dispatch($page, $context);
                }

                if (!empty($fragment)) {
                    return app(\Flute\Admin\UI\Routing\FragmentController::class)->show($page, $context);
                }

                return app(\Flute\Admin\UI\Routing\PageController::class)->show($page, $context);
            })
            ->middleware(['can:admin', 'csrf'])
            ->defaults(\Flute\Core\Http\WriteGuard::ACTION_ROUTE, true));
    }

    public function loadComponents(): void
    {
        $this->registerComponents(template()->getBlade()->compiler());
    }

    public function warmupViews(): int
    {
        $template = template();
        $compiler = clone $template->getBlade()->compiler();
        if (!$compiler instanceof TemplateCompiler) {
            return 0;
        }

        $template->addNamespace('admin', path(self::VIEWS));
        $this->registerComponents($compiler);

        return $template->compileViews($compiler, ['admin', 'admin-ui', 'ui']);
    }

    private function registerComponents(BladeCompiler $compiler): void
    {
        $cacheKey = 'admin_components_cache';
        $this->componentsCache = !is_debug() ? cache()->get($cacheKey) : null;

        if ($this->componentsCache !== null && isset($this->componentsCache['popover'])) {
            foreach ($this->componentsCache as $alias => $componentView) {
                $compiler->component((string) $componentView, (string) $alias);
            }

            return;
        }

        $componentsDir = path('app/Core/Modules/Admin/Resources/views/components');
        $this->componentsCache = [];

        if (is_dir($componentsDir)) {
            $componentFiles = template()->getBladeFiles($componentsDir);

            foreach ($componentFiles as $componentFile) {
                $relativePath = str_replace([$componentsDir . DIRECTORY_SEPARATOR, '.blade.php'], '', $componentFile);
                $alias = str_replace(DIRECTORY_SEPARATOR, '.', $relativePath);

                $componentView = 'Core.Modules.Admin.Resources.views.components.' . $alias;
                $this->componentsCache[$alias] = $componentView;

                $compiler->component($componentView, $alias);
            }

            if (!empty($this->componentsCache) && !is_debug()) {
                cache()->set($cacheKey, $this->componentsCache, 86400); // 1 day
            }
        }
    }

    public function getModuleMenuItems(): array
    {
        return $this->packageFactory->getModuleMenuItems();
    }

    private function recompileTranslations(): void
    {
        $flushed = Support\AbstractAdminPackage::$flushedLocales;
        if (empty($flushed)) {
            return;
        }

        $translationService = translation();
        foreach (array_keys($flushed) as $locale) {
            $translationService->getTranslator()->getCatalogue($locale);
        }
    }
}
