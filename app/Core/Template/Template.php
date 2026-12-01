<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Clickfwd\Yoyo\Yoyo;
use Exception;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\ProjectPath;
use Flute\Core\Template\Concerns\TemplateCore\HandlesBladeSetup;
use Flute\Core\Template\Concerns\TemplateCore\HandlesComponents;
use Flute\Core\Template\Concerns\TemplateCore\HandlesGlobals;
use Flute\Core\Template\Concerns\TemplateCore\HandlesSections;
use Flute\Core\Template\Concerns\TemplateCore\HandlesTemplateRendering;
use Flute\Core\Template\Concerns\TemplateCore\HandlesThemeCache;
use Flute\Core\Template\Contracts\ViewServiceInterface;
use Flute\Core\Template\Controllers\YoyoController;
use Flute\Core\Theme\ThemeManager;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class Template extends AbstractTemplateInstance implements ViewServiceInterface
{
    use HandlesBladeSetup;
    use HandlesComponents;
    use HandlesGlobals;
    use HandlesSections;
    use HandlesTemplateRendering;
    use HandlesThemeCache;

    protected const LIVE_COMPONENT_PATH = '/live';
    protected const LIVE_COMPONENT_ADMIN_PATH = '/admin/live';

    protected ?string $currentTheme = null;
    protected array $themeData = [];
    protected Blade $blade;
    protected Factory $viewFactory;
    protected TemplateAssets $templateAssets;
    protected string $viewsPath;
    protected string $cachePath;

    protected array $assetAliases = [
        'animate' => '/assets/css/libs/animate.min.css',
        'montserrat' => '/assets/fonts/montserrat/montserrat.css',
        'grid' => '/assets/css/libs/bootstrap-grid.min.css',
        'floating' => '/assets/js/libs/floating.js',
    ];

    protected FluteBladeApplication $fluteBladeApp;
    protected Yoyo $yoyo;
    protected RouterInterface $router;
    protected array $globals = [];
    protected ThemeManager $themeManager;
    protected array $sectionPushes = [];

    private bool $resolvingSections = false;

    private ?bool $partialAnswer = null;

    /** @var array<string, string> */
    private array $assetUrls = [];

    protected static self $instance;

    protected array $componentCache = [];
    protected string $standardTheme = 'standard';
    protected array $loadedStyles = [];
    private bool $liveEndpointIsAdmin = false;
    protected array $loadedScripts = [];
    protected ?array $cachedFallbackOrder = null;

    protected int $maxComponentCacheSize = 500;

    public function __construct(
        TemplateAssets $templateAssets,
        RouterInterface $router,
        ThemeManager $themeManager,
        ?string $viewsPath = null,
        ?string $cachePath = null,
    ) {
        self::$instance = $this;

        $this->templateAssets = $templateAssets;
        $this->router = $router;
        $this->themeManager = $themeManager;

        $this->viewsPath = $viewsPath ?? path('app');
        $this->cachePath = $cachePath ?? self::compiledDirectory();

        $this->initTheme();

        $this->setupBlade();
        $this->addTranslateDirective();

        $this->templateAssets->init($this, $this->assetContext());

        $this->loadComponents();
    }

    /**
     * @throws RuntimeException
     */
    public function setTheme(string $themeName): void
    {
        try {
            $this->themeManager->setTheme($themeName);
            $this->currentTheme = $this->themeManager->getCurrentTheme();
            $this->themeData = $this->themeManager->getThemeData($this->currentTheme) ?? [];

            $this->clearThemeCache();

            $this->loadComponents();
        } catch (Throwable $e) {
            logs('templates')->error("Failed to set theme '{$themeName}': " . $e->getMessage());
            $this->fallbackToDefaultTheme();
        }
    }

    public function warmupViews(): int
    {
        $compiler = clone $this->getBlade()->compiler();
        if (!$compiler instanceof TemplateCompiler) {
            return 0;
        }

        return $this->compileViews($compiler);
    }

    /**
     * @param list<string>|null $namespaces null = the site's views; a list = the admin's, plus the admin views that
     * modules keep in their own namespace (their components exist only once the admin registered its own)
     */
    public function compileViews(TemplateCompiler $compiler, ?array $namespaces = null): int
    {
        $finder = $this->viewFinder();
        $files = [];
        foreach ($finder->getHints() as $namespace => $hints) {
            $listed = in_array($namespace, $namespaces ?? [], true);
            if (!$listed && str_starts_with($namespace, 'admin')) {
                continue;
            }
            foreach (array_filter($hints, is_dir(...)) as $directory) {
                foreach ($this->getBladeFiles($directory) as $file) {
                    if ($listed || self::isAdminView($file) === ( $namespaces !== null )) {
                        $files[] = $file;
                    }
                }
            }
        }

        foreach ($compiler->getClassComponentAliases() as $view) {
            if (class_exists($view)) {
                continue;
            }

            try {
                $files[] = $finder->find($view);
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        $compiled = 0;
        foreach (array_unique($files) as $file) {
            try {
                if (str_ends_with($file, '.blade.php') && $compiler->warmView($file)) {
                    ++$compiled;
                }
            } catch (Throwable $e) {
                logs('templates')->warning('Blade warmup failed for ' . $file . ': ' . $e->getMessage());
            }
        }

        return $compiled;
    }

    public static function isAdminView(string $file): bool
    {
        $file = str_replace('\\', '/', $file);
        $root = str_replace('\\', '/', BASE_PATH);

        return stripos(str_starts_with($file, $root) ? substr($file, strlen($root)) : $file, '/admin/') !== false;
    }

    public function getYoyo(): Yoyo
    {
        return $this->yoyo;
    }

    /** Where compiled views go; a test run points `VIEWS_DIRECTORY` at its own folder. */
    public static function compiledDirectory(): string
    {
        return ProjectPath::resolve(getenv('VIEWS_DIRECTORY') ?: 'storage/app/views');
    }

    public static function getInitializedInstance(): ?self
    {
        return self::$instance ?? null;
    }

    /**
     * Legacy live components post to the site's endpoint or the admin's; a worker builds this once, so the admin picks its own per request.
     */
    public function useLiveEndpoint(bool $admin): void
    {
        $options = [
            'url' => url($admin ? self::LIVE_COMPONENT_ADMIN_PATH : self::LIVE_COMPONENT_PATH),
            'scriptsPath' => url('assets/js/htmx/'),
            'historyEnabled' => true,
        ];

        // Yoyo keeps its options in a static that only a constructor writes.
        \Clickfwd\Yoyo\Services\Configuration::getInstance($options);
        new \Clickfwd\Yoyo\Services\Configuration($options);
        // And its request in another, built from $_REQUEST and $_SERVER the first time a component asks.
        ( new \ReflectionProperty(Yoyo::class, 'request') )->setValue(null, null);
        $this->liveEndpointIsAdmin = $admin;
    }

    public function setYoyoRoute(): void
    {
        try {
            $path = $this->liveEndpointIsAdmin ? self::LIVE_COMPONENT_ADMIN_PATH : self::LIVE_COMPONENT_PATH;
            // GET renders a component, POST dispatches its actions. Never any():
            // it would expose the action dispatcher on methods the csrf
            // middleware treats as safe.
            $this->router
                ->match(['GET', 'POST'], $path, [YoyoController::class, 'handle'])
                ->middleware(['web', 'csrf'])
                // A worker registers the admin endpoint next to the site's, which already holds the name.
                ->name($this->router->hasNamedRoute('yoyo.update') ? 'yoyo.update.admin' : 'yoyo.update');
        } catch (Throwable $e) {
            logs()->error('Exception while registering Yoyo route: ' . $e->getMessage());
            if (is_debug()) {
                throw $e;
            }
        }
    }

    public function addNamespace(string $namespace, string|array $hints): self
    {
        // The finder appends: a path registered on every admin request of a worker would be searched that many times.
        $known = $this->viewFinder()->getHints()[$namespace] ?? [];
        $hints = array_values(array_diff((array) $hints, $known));

        if ($hints === []) {
            return $this;
        }

        $this->blade->addNamespace($namespace, $hints);

        return $this;
    }

    /**
     * Seam: lets a module override flute:: views (pages, layouts, partials; not <x-*> components) without editing the theme; call from boot().
     */
    public function overrideViews(string $directory): self
    {
        if (is_dir($directory)) {
            $this->viewFactory->prependNamespace('flute', $directory);
        }

        return $this;
    }

    protected function viewFinder(): FileViewFinder
    {
        $finder = $this->viewFactory->getFinder();

        if (!$finder instanceof FileViewFinder) {
            throw new \LogicException('The Blade view finder must be a ' . FileViewFinder::class);
        }

        return $finder;
    }

    public function getBlade(): Blade
    {
        return $this->blade;
    }

    public function getAsset(string $assetKey): string
    {
        // A page asks for the same few files (a default avatar per name): one stat per file, not per call.
        return $this->assetUrls[$assetKey] ??= $this->assetUrl($assetKey);
    }

    private function assetUrl(string $assetKey): string
    {
        $assetPath = $this->assetAliases[$assetKey] ?? trim($assetKey, '/');
        $url = url($assetPath)->get();

        // A file served as is gets its mtime in the URL, like compiled assets: the server may then let the browser
        // keep it for a year (immutable) and an edit still reaches everyone. Fonts are left alone — a preload has to
        // match the URL their stylesheet asks for.
        if (preg_match('/^[\w\/.-]+\.(?:css|js|mjs|svg|png|jpe?g|webp|avif|gif)$/i', $assetPath) === 1) {
            $mtime = @filemtime(BASE_PATH . 'public/' . ltrim($assetPath, '/'));
            if ($mtime !== false) {
                $url .= '?v=' . $mtime;
            }
        }

        return $url;
    }

    public function render(string $template, array $context = [], array $mergeData = []): View
    {
        if (!empty($this->themeData['layout_arguments'])) {
            $this->blade->share($this->themeData['layout_arguments']);
        }

        return $this->runTemplate($template, $context, $mergeData);
    }

    /**
     * @throws Exception
     */
    public function renderError(int $errorCode, array $variables = []): View
    {
        $hint = !is_installed() ? 'installer' : ( $this->isAdminPath() ? 'admin' : 'flute' );

        return $this->render("{$hint}::pages.error", array_merge(['code' => $errorCode], $variables));
    }

    public function getTemplatePath(string $filename): string
    {
        return sprintf('%s/%s', $this->viewsPath, $filename);
    }

    /**
     * @throws Exception
     */
    public function runString(string $html, array $params = []): string
    {
        return Yoyo::getViewProvider()->getProviderInstance()->compiler()->renderString($html, $params);
    }

    public function getTemplateAssets(): TemplateAssets
    {
        return $this->templateAssets;
    }

    public function registerComponent(string $name, ?string $component = null): void
    {
        Yoyo::registerComponent($name, $component);
    }

    /** Which stylesheet set the page being rendered takes: the admin's, or the site's. */
    public function assetContext(): string
    {
        return $this->isAdminPath() ? 'admin' : 'main';
    }

    protected function isAdminPath(): bool
    {
        if (!is_admin_path()) {
            return false;
        }

        try {
            return user()->can('admin');
        } catch (Throwable $e) {
            logs('templates')->warning('Unable to resolve admin template context: ' . $e->getMessage());

            return false;
        }
    }
}
