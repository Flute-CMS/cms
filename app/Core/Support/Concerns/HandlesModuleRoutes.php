<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns;

use Flute\Core\Cache\CacheKeys;
use InvalidArgumentException;

trait HandlesModuleRoutes
{
    public function loadViewPages(): void
    {
        if (!$this->layout()->hasDir('Resources/pages')) {
            return;
        }

        $viewPagesCacheKey = "module.{$this->getModuleName()}.view_pages_loaded";
        if (isset($this->loadedStatus[$viewPagesCacheKey])) {
            return;
        }

        $namespace = $this->kebabCase($this->getModuleName());
        $this->loadViews('Resources/pages', $namespace);

        $this->recursivelyRegisterViewPages($this->getModulePath('Resources/pages'), '');
        $this->loadedStatus[$viewPagesCacheKey] = true;
    }

    public function loadRouterAttributes(): void
    {
        $attributesCacheKey = "module.{$this->getModuleName()}.router_attributes_loaded";
        if (isset($this->loadedStatus[$attributesCacheKey])) {
            return;
        }

        $layout = $this->layout();
        if (!$layout->exists()) {
            logs('modules')->warning(
                "Module {$this->getModuleName()} is registered but its directory is missing; skipping attribute routes.",
            );

            return;
        }

        $hasHttpControllers = $layout->hasDir('Http/Controllers');
        $hasControllers = $layout->hasDir('Controllers');

        if (!$hasHttpControllers && !$hasControllers) {
            return;
        }

        try {
            if ($hasHttpControllers) {
                router()->registerAttributeRoutes([$this->getModulePath(
                    'Http/Controllers',
                )], "Flute\\Modules\\{$this->getModuleName()}\\Http\\Controllers");
            }

            if ($hasControllers) {
                router()->registerAttributeRoutes([$this->getModulePath(
                    'Controllers',
                )], "Flute\\Modules\\{$this->getModuleName()}\\Controllers");
            }

            foreach ($layout->submodules() as $submodule) {
                router()->registerAttributeRoutes([$this->getModulePath(
                    "Submodules/{$submodule}/Controllers",
                )], "Flute\\Modules\\{$this->getModuleName()}\\Submodules\\{$submodule}\\Controllers");
            }

            $this->loadedStatus[$attributesCacheKey] = true;
        } catch (\Throwable $e) {
            logs()->error("Error loading route attributes in module {$this->getModuleName()}: " . $e->getMessage());
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function loadViews(string $viewDirectory, string $namespace): void
    {
        // Keyed by directory too: Resources/pages and Resources/views share the module's namespace.
        $viewsCacheKey = "module.{$this->getModuleName()}.views_{$namespace}_{$viewDirectory}_loaded";
        if (isset($this->loadedStatus[$viewsCacheKey])) {
            return;
        }

        $fullPath = $this->getModulePath($viewDirectory);

        if (!$this->layout()->hasDir($viewDirectory)) {
            if (function_exists('logs')) {
                logs()->warning("View directory does not exist: {$fullPath}");
            }

            return;
        }

        $this->namespace = $namespace;
        template()->addNamespace($namespace, $fullPath);
        \Flute\Core\Template\ScopedStyles::alias($namespace, $this->layout()->realRoot());
        $this->loadedStatus[$viewsCacheKey] = true;
    }

    /** The finder walks subdirectories itself, so `sub/page.blade.php` answers `/sub/page` and `sub/index` answers `/sub`. */
    protected function recursivelyRegisterViewPages(string $directory, string $prefix): void
    {
        $cacheKey = "module.{$this->getModuleName()}.view_pages." . md5($directory . $prefix) . '.v2';

        $routes = cache()->callback(
            $cacheKey,
            function () use ($directory, $prefix) {
                $namespace = $this->kebabCase($this->getModuleName());
                $routes = [];

                foreach ($this->getFilesFromDirectory($directory) as $file) {
                    if ($file->isDir() || $file->getExtension() !== 'php') {
                        continue;
                    }

                    $relativePath = str_replace(
                        '\\',
                        '/',
                        ltrim(str_replace($directory, '', $file->getPathname()), DIRECTORY_SEPARATOR),
                    );
                    $page = (string) preg_replace('~(\.blade)?\.php$~', '', $relativePath);

                    $routes[] = [
                        'uri' => trim($prefix . '/' . (string) preg_replace('~(^|/)index$~', '', $page), '/'),
                        'view' => $namespace . '::' . $page,
                    ];
                }

                return $routes;
            },
            $this->defaultCacheDuration,
            [CacheKeys::moduleTag($this->getModuleName())],
        );

        foreach ($routes as $route) {
            router()->view($route['uri'], $route['view']);
        }
    }
}
