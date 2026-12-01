<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns\TemplateCore;

use Clickfwd\Yoyo\Blade\YoyoBladeCompilerEngine;
use Clickfwd\Yoyo\Blade\YoyoBladeDirectives;
use Clickfwd\Yoyo\ViewProviders\BladeViewProvider;
use Clickfwd\Yoyo\Yoyo;
use Flute\Core\Modules\Icons\Components\IconComponent;
use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Template\Blade;
use Flute\Core\Template\CompiledViewFilesystem;
use Flute\Core\Template\Events\TemplateInitialized;
use Flute\Core\Template\FluteBladeApplication;
use Flute\Core\Template\TemplateCompiler;
use Flute\Core\Theme\ThemePreview;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\DynamicComponent;
use Illuminate\View\ViewException;

trait HandlesBladeSetup
{
    public function addDirective(string $name, callable $function): void
    {
        $this->blade->directive($name, $function);
    }

    protected function setupBlade(): void
    {
        $this->fluteBladeApp = FluteBladeApplication::getInstance();

        $this->fluteBladeApp->bind(\Illuminate\Contracts\Foundation\Application::class, FluteBladeApplication::class);

        $this->fluteBladeApp->alias('view', ViewFactory::class);

        if (!is_dir($this->cachePath)) {
            @mkdir($this->cachePath, 0o775, true);
        }

        if (PHP_OS_FAMILY !== 'Windows' && is_dir($this->cachePath) && !is_writable($this->cachePath)) {
            @chmod($this->cachePath, 0o775);
        }

        // A compiled view is published beside and renamed into place (`CompiledViewFilesystem`), so a
        // request including it mid-write rendered nothing; the same publication drops the OPcache
        // entry the rename would otherwise leave stale.
        $this->fluteBladeApp->singleton('files', static fn() => new CompiledViewFilesystem());

        // Blade's own provider binds the stock compiler while the Blade instance is built; an extender outlives that bind.
        $this->fluteBladeApp->extend('blade.compiler', static function (BladeCompiler $stock, $app): BladeCompiler {
            if ($stock instanceof TemplateCompiler) {
                return $stock;
            }

            $compiler = new TemplateCompiler($app['files'], $app['config']['view.compiled']);
            $compiler->component('dynamic-component', DynamicComponent::class);

            return $compiler;
        });

        $this->blade = new Blade($this->viewsPath, $this->cachePath, $this->fluteBladeApp);
        $this->viewFactory = $this->fluteBladeApp->get('view');

        // Persist the resolved view map across requests; the stock finder re-runs stat() searches for every component each request.
        try {
            $existingFinder = $this->viewFactory->getFinder();
            if (
                $existingFinder instanceof \Illuminate\View\FileViewFinder
                && !$existingFinder instanceof \Flute\Core\Template\CachingViewFinder
            ) {
                $cachingFinder = new \Flute\Core\Template\CachingViewFinder(
                    new \Illuminate\Filesystem\Filesystem(),
                    $existingFinder->getPaths(),
                    $existingFinder->getExtensions(),
                );

                foreach ($existingFinder->getHints() as $namespace => $hints) {
                    $cachingFinder->addNamespace($namespace, $hints);
                }

                $this->viewFactory->setFinder($cachingFinder);
            }
        } catch (\Throwable $e) {
            unset($e);

            // Fall back to the stock finder; resolution still works.
        }

        $this->blade->if('auth', static fn() => user()->isLoggedIn());
        $this->blade->if('guest', static fn() => !user()->isLoggedIn());
        $this->blade->if('can', static fn($ability, $arguments = []) => user()->can($ability));
        $this->blade->if('cannot', static fn($ability, $arguments = []) => !user()->can($ability));

        $this->blade->directive('asset', static fn($expression) => "<?php echo asset({$expression}); ?>");
        $this->blade->directive('lang', static fn($expression) => "<?php echo __({$expression}); ?>");
        $this->blade->directive('nonce', static fn() => '<?php echo \\Flute\\Core\\Http\\CspNonce::attribute(); ?>');

        $this->addGlobal('app', app());

        $compiler = $this->blade->compiler();
        if ($compiler instanceof TemplateCompiler && ThemePreview::replacesActive()) {
            $compiler->compileApart();
        }
        $this->fluteBladeApp->make('view.engine.resolver')->register('blade', static fn() => new class(
            $compiler,
        ) extends YoyoBladeCompilerEngine {
            private string $table = '';

            /** The engine remembers which views it compiled by source path: under another table they are not. */
            public function get($path, array $data = [])
            {
                $table = $this->compiler instanceof TemplateCompiler ? $this->compiler->tableHash() : '';

                if ($table !== $this->table) {
                    $this->table = $table;
                    $this->compiledOrNotExpired = [];
                }

                // Marked before the include, so a compiled file removed in between is compiled again, not an error.
                if (!isset($this->compiledOrNotExpired[$path])) {
                    if ($this->compiler->isExpired($path)) {
                        $this->compiler->compile($path);
                    }

                    $this->compiledOrNotExpired[$path] = true;
                }

                return parent::get($path, $data);
            }

            protected function evaluatePath($__path, $__data)
            {
                // Maintenance removes old draft-theme files: a missing one is reported so get() compiles it again,
                // where a live component's include would only warn and the stat cache would still see it.
                if (str_contains($__path, '/' . TemplateCompiler::PREVIEWS . '/')) {
                    clearstatcache(true, $__path);

                    if (!is_file($__path)) {
                        throw new ViewException("File does not exist at path {$__path}.");
                    }
                }

                // Compiled views are written atomically (tmp+rename), so while one is young OPcache's
                // update protection is all that keeps a cold page re-parsing its ~500 view files.
                return CompiledPaths::includeFresh($__path, fn() => parent::evaluatePath($__path, $__data));
            }
        });
        new YoyoBladeDirectives($this->blade);

        $this->yoyo = new Yoyo($this->fluteBladeApp);

        $this->useLiveEndpoint($this->isAdminPath());

        $this->yoyo->registerViewProvider(fn() => new BladeViewProvider($this->blade));

        if (!$this->getGlobal('errors')) {
            $this->addGlobal('errors', new ViewErrorBag());
        }

        Yoyo::getViewProvider()
            ->getProviderInstance()
            ->composer('*', function ($view) {
                \Flute\Core\Template\ScopedStyles::seen($view->getName(), $view->getPath());

                $view->with('sections', $this->sectionMarkup());
            });

        app()->bind('flute.view.engine', $this->getBlade());

        $this->blade->compiler()->component(IconComponent::class, 'icon');

        $iconFinder = app()->get(IconFinder::class);

        $iconFinder->registerIconDirectory('fa', storage_path('app/icons/fontawesome'));
        $iconFinder->registerIconDirectory('ph', storage_path('app/icons/phosphoricons'));
        $iconFinder->registerIconDirectory('si', storage_path('app/icons/simpleicons'));
        $iconFinder->registerIconDirectory('lu', storage_path('app/icons/lucide'));
        $iconFinder->registerIconDirectory('tb', storage_path('app/icons/tabler'));
        $iconFinder->registerIconDirectory('sl', storage_path('app/icons/solar'));
        // First-party marks (`flute.ai`): source SVGs ship in the repo, the sprite is built on first use.
        $iconFinder->registerIconDirectory('flute', path('app/Core/Modules/Icons/Resources/flute'));

        events()->dispatch(new TemplateInitialized($this), TemplateInitialized::NAME);

        $this->setYoyoRoute();
    }

    protected function addTranslateDirective(): void
    {
        $this->blade->directive('t', static fn($expression) => "<?php echo __({$expression}); ?>");
    }
}
