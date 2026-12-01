<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Page\Widgets\Contracts\WidgetInterface;
use Flute\Core\Template\ScopedStyles;
use InvalidArgumentException;
use Throwable;

trait HandlesModuleAssets
{
    /**
     * @throws InvalidArgumentException
     */
    public function loadScss(string $assetsFile): void
    {
        if ($this->shouldSkipScssAsset()) {
            return;
        }

        $sheet = $this->layout()->sheet($assetsFile);

        if ($sheet === null) {
            throw new InvalidArgumentException("Assets file does not exist: {$this->getModulePath($assetsFile)}");
        }

        // Sent only where the module renders a view, not in the site's master stylesheet.
        ScopedStyles::register($this->layout()->realRoot(), $sheet);
    }

    protected function shouldSkipScssAsset(): bool
    {
        return $this->skipsScss ??= $this->isScsslessRequest();
    }

    private function isScsslessRequest(): bool
    {
        if (is_cli()) {
            // Not ArgvInput: it warns on a bare "-" argument, and a script that boots the app prints that warning.
            $command = current(array_filter(
                array_slice($_SERVER['argv'] ?? [], 1),
                static fn(mixed $arg): bool => !str_starts_with((string) $arg, '-'),
            ));

            return !in_array($command, ['optimize', 'cache:warmup'], true);
        }

        try {
            $request = request();
            $path = '/' . ltrim($request->getPathInfo(), '/');

            // A prefetch is the page the visitor will see: without the module's sheet it would paint unstyled.
            return $path === '/api' || str_starts_with($path, '/api/');
        } catch (Throwable) {
            return false;
        }
    }

    public function loadWidgets(): void
    {
        $widgetsCacheKey = "module.{$this->getModuleName()}.widgets_loaded";
        if (isset($this->loadedStatus[$widgetsCacheKey])) {
            return;
        }

        $widgetsDirectory = $this->getModulePath('Widgets');

        if (!is_dir($widgetsDirectory)) {
            return;
        }

        $moduleNamespace = "Flute\\Modules\\{$this->getModuleName()}\\Widgets";
        $widgets = [];

        $this->scanForWidgets($widgetsDirectory, $moduleNamespace, $widgets);

        if (!empty($widgets)) {
            $this->registerWidgets($widgets);
            $this->loadedStatus[$widgetsCacheKey] = true;
        }
    }

    public function registerWidgets(array $widgets): void
    {
        $widgetManager = app(WidgetManager::class);

        foreach ($widgets as $key => $widget) {
            try {
                $widgetManager->registerWidget($key, $widget);
            } catch (\Throwable $e) {
                logs('modules')->error("Error registering widget {$key}: " . $e->getMessage());
            }
        }
    }

    public function loadWidget(string $name, string $class): void
    {
        try {
            if (!class_exists($class) && class_exists($name)) {
                [$name, $class] = [$class, $name];
            }

            app(WidgetManager::class)->registerWidget($name, $class);
        } catch (\Throwable $e) {
            logs('modules')->error("Error registering widget {$name}: " . $e->getMessage());
        }
    }

    public function loadComponents(): void
    {
        $componentsCacheKey = "module.{$this->getModuleName()}.components_loaded";
        if (isset($this->loadedStatus[$componentsCacheKey])) {
            return;
        }

        $componentsDirectory = $this->getModulePath('Components');

        if (!is_dir($componentsDirectory)) {
            return;
        }

        $moduleNamespace = "Flute\\Modules\\{$this->getModuleName()}\\Components";

        $components = [];

        $this->scanForComponents($componentsDirectory, $moduleNamespace, $components);

        if (!empty($components)) {
            $this->registerComponents($components);
            $this->loadedStatus[$componentsCacheKey] = true;
        }
    }

    public function registerComponents(array $components): void
    {
        try {
            if (class_exists('Clickfwd\\Yoyo\\Yoyo')) {
                \Clickfwd\Yoyo\Yoyo::registerComponents($components);
            }
        } catch (\Throwable $e) {
            if (is_debug()) {
                throw $e;
            }

            logs('modules')->error('Failed to register components: ' . $e->getMessage());
        }
    }

    /** @param NotificationTemplateProviderInterface|class-string<NotificationTemplateProviderInterface> $provider */
    public function registerNotificationTemplates(NotificationTemplateProviderInterface|string $provider): void
    {
        if (!function_exists('notification_templates')) {
            logs('modules')->warning(
                'notification_templates() helper not available for module: ' . $this->getModuleName(),
            );

            return;
        }

        try {
            notification_templates()->registerProvider($provider);
        } catch (Throwable $e) {
            logs('modules')->error(
                'Failed to register notification templates for ' . $this->getModuleName() . ': ' . $e->getMessage(),
            );
        }
    }

    protected function scanForWidgets(string $directory, string $namespace, array &$widgets): void
    {
        $moduleName = $this->getModuleName();
        $cacheKey = "module.{$moduleName}.widgets." . md5($directory . $namespace);

        $foundWidgets = cache()->callback(
            $cacheKey,
            function () use ($directory, $namespace) {
                $foundWidgets = [];
                foreach ($this->getFilesFromDirectory($directory) as $file) {
                    if ($file->getExtension() !== 'php') {
                        continue;
                    }

                    $className = pathinfo($file->getBasename(), PATHINFO_FILENAME);
                    $fullyQualifiedClassName = $namespace . '\\' . $className;

                    $fullPath = $file->getPathname();
                    if (is_file($fullPath)) {
                        @require_once $fullPath;
                    }

                    if (!is_subclass_of($fullyQualifiedClassName, WidgetInterface::class, true)) {
                        continue;
                    }

                    if (!isset($foundWidgets[$className])) {
                        $foundWidgets[$className] = $fullyQualifiedClassName;
                    }

                    $base = preg_replace('/Widget$/', '', $className);
                    if ($base !== '') {
                        if (!isset($foundWidgets[$base])) {
                            $foundWidgets[$base] = $fullyQualifiedClassName;
                        }

                        $kebab = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $base));
                        if ($kebab && !isset($foundWidgets[$kebab])) {
                            $foundWidgets[$kebab] = $fullyQualifiedClassName;
                        }

                        $kebabUcFirst = ucfirst($kebab);
                        if ($kebabUcFirst && !isset($foundWidgets[$kebabUcFirst])) {
                            $foundWidgets[$kebabUcFirst] = $fullyQualifiedClassName;
                        }
                    }
                }

                return $foundWidgets;
            },
            $this->defaultCacheDuration,
            [CacheKeys::moduleTag($moduleName)],
        );

        $widgets = array_merge($widgets, $foundWidgets);
    }

    protected function scanForComponents(string $directory, string $namespace, array &$components): void
    {
        $moduleName = $this->getModuleName();
        $cacheKey = "module.{$moduleName}.components." . md5($directory . $namespace);

        $foundComponents = cache()->callback(
            $cacheKey,
            function () use ($directory, $namespace) {
                $foundComponents = [];
                foreach ($this->getFilesFromDirectory($directory) as $file) {
                    if ($file->isDir()) {
                        $this->scanForComponents(
                            $file->getPathname(),
                            $namespace . '\\' . $file->getBasename(),
                            $foundComponents,
                        );

                        continue;
                    }

                    if ($file->getExtension() !== 'php') {
                        continue;
                    }

                    $className = pathinfo($file->getBasename(), PATHINFO_FILENAME);
                    $fullyQualifiedClassName = $namespace . '\\' . $className;

                    if (!class_exists($fullyQualifiedClassName)) {
                        continue;
                    }

                    $componentName = $this->kebabCase($className);
                    $foundComponents[$componentName] = $fullyQualifiedClassName;
                }

                return $foundComponents;
            },
            $this->defaultCacheDuration,
            [CacheKeys::moduleTag($moduleName)],
        );

        $components = array_merge($components, $foundComponents);
    }
}
