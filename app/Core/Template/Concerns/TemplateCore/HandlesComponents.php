<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns\TemplateCore;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

trait HandlesComponents
{
    /** @var array<string, list<string>> the directories {@see overrideModuleViews()} put in front, by namespace */
    private array $moduleOverrides = [];

    /**
     * @return list<string>
     */
    public function getBladeFiles(string $dir): array
    {
        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_contains($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Module views the themes override: `Themes/<theme>/views/modules/<namespace>/<same relative path>`.
     * Engine namespaces are not overridable this way (`flute` has its own theme chain).
     *
     * @param array<array-key, string> $themes the hierarchy, child first
     * @return array<string, list<string>> namespace => directories, child first
     */
    public static function moduleViewOverrides(array $themes, string $appPath): array
    {
        $overrides = [];

        foreach ($themes as $theme) {
            $root = "{$appPath}/Themes/{$theme}/views/modules";

            if (!is_dir($root)) {
                continue;
            }

            foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $namespace = basename($dir);

                if (preg_match('/^(flute|sections|admin.*|studio.*)$/', $namespace) !== 1) {
                    $overrides[$namespace][] = $dir;
                }
            }
        }

        return $overrides;
    }

    /**
     * Overrides apply to public pages only: an admin screen keeps the module's own view. Decided per request, since a resident worker serves many.
     */
    public function syncModuleOverrides(): void
    {
        $this->overrideModuleViews($this->getThemeFallbackOrder());
    }

    /** Put in front of the module's own directories, so the theme wins whether the module registers before or after. */
    protected function overrideModuleViews(array $themes): void
    {
        try {
            $admin = is_admin_path();
        } catch (\Throwable) {
            $admin = false;
        }

        $want = $admin ? [] : self::moduleViewOverrides($themes, $this->viewsPath);

        if ($want === $this->moduleOverrides) {
            return;
        }

        $finder = $this->viewFinder();
        $hints = $finder->getHints();

        foreach (array_keys($this->moduleOverrides + $want) as $namespace) {
            $own = array_values(array_diff($hints[$namespace] ?? [], $this->moduleOverrides[$namespace] ?? []));
            $finder->replaceNamespace($namespace, $own);
            // Also with nothing to add: prepending is what makes the finder drop the names it resolved before.
            $finder->prependNamespace($namespace, $want[$namespace] ?? []);
            $finder->flush();
        }

        $this->moduleOverrides = $want;
    }

    protected function loadComponents(): void
    {
        if (!is_installed()) {
            return;
        }

        if ($this->isAdminPath()) {
            // Admin pages skip theme component discovery, but still render
            // theme views (e.g. flute::pages.reauth) — the namespace must exist.
            $this->setupThemeNamespaces();

            return;
        }

        $cacheKey = "flute.template.components.{$this->currentTheme}";

        if (isset($this->componentCache[$cacheKey])) {
            $this->registerCachedComponents($this->componentCache[$cacheKey]);
            $this->setupThemeNamespaces();

            return;
        }

        $components = cache()->callback(
            $cacheKey,
            function () {
                $components = [];
                $themes = $this->getThemeFallbackOrder();

                foreach ($themes as $theme) {
                    $componentsDir = $this->getTemplatePath("Themes/{$theme}/views/components");

                    if (is_dir($componentsDir)) {
                        $themeComponents = $this->discoverComponents($componentsDir, $theme);

                        foreach ($themeComponents as $alias => $componentData) {
                            if (!isset($components[$alias])) {
                                $components[$alias] = $componentData;
                            }
                        }
                    }
                }

                return $components;
            },
            3600,
        );

        $this->addToComponentCache($cacheKey, $components);
        $this->registerCachedComponents($components);

        $this->setupThemeNamespaces();
    }

    protected function discoverComponents(string $componentsDir, string $theme): array
    {
        $components = [];
        $componentFiles = $this->getBladeFiles($componentsDir);

        foreach ($componentFiles as $componentFile) {
            $relativePath = str_replace([$componentsDir . DIRECTORY_SEPARATOR, '.blade.php'], '', $componentFile);
            $alias = str_replace(DIRECTORY_SEPARATOR, '.', $relativePath);
            $componentView = "Themes.{$theme}.views.components." . $alias;

            $components[$alias] = [
                'view' => $componentView,
                'theme' => $theme,
                'path' => $componentFile,
            ];
        }

        return $components;
    }

    protected function registerCachedComponents(array $components): void
    {
        foreach ($components as $alias => $componentData) {
            $this->blade->compiler()->component($componentData['view'], $alias);
        }
    }

    protected function setupThemeNamespaces(): void
    {
        static $initialized = false;

        if ($initialized) {
            return;
        }

        $themes = $this->getThemeFallbackOrder();
        $viewPaths = [];

        foreach ($themes as $theme) {
            $themePath = $this->getTemplatePath("Themes/{$theme}/views");
            if (is_dir($themePath)) {
                $viewPaths[] = $themePath;
            }
        }

        if (!empty($viewPaths)) {
            $this->addNamespace('flute', $viewPaths);
        }

        $this->overrideModuleViews($themes);

        foreach ($themes as $theme) {
            $sassPath = $this->getTemplatePath("Themes/{$theme}/assets/sass");
            if (is_dir($sassPath)) {
                $this->templateAssets->addImportPath($sassPath);
            }
        }

        $initialized = true;
    }
}
