<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns\TemplateCore;

use Flute\Core\Template\ThemeFallbackResolver;
use Flute\Core\Theme\ThemeManager;
use RuntimeException;
use Throwable;

trait HandlesThemeCache
{
    protected function clearThemeCache(): void
    {
        $this->componentCache = [];
        $this->cachedFallbackOrder = null;
    }

    protected function addToComponentCache(string $key, array $value): void
    {
        if (count($this->componentCache) >= $this->maxComponentCacheSize) {
            array_shift($this->componentCache);
        }
        $this->componentCache[$key] = $value;
    }

    protected function getThemeFallbackOrder(): array
    {
        if ($this->cachedFallbackOrder !== null) {
            return $this->cachedFallbackOrder;
        }

        return $this->cachedFallbackOrder = ThemeFallbackResolver::getThemeHierarchy(
            $this->currentTheme,
            $this->standardTheme,
        );
    }

    protected function initTheme(): void
    {
        try {
            $this->currentTheme = $this->themeManager->getCurrentTheme();
            $this->themeData = $this->themeManager->getThemeData($this->currentTheme) ?? [];

            if (empty($this->themeData)) {
                $this->fallbackToDefaultTheme();
            }
        } catch (Throwable $e) {
            logs('templates')->error('Failed to initialize theme: ' . $e->getMessage());
            $this->fallbackToDefaultTheme();
        }

        app()->setTheme($this->currentTheme);
    }

    protected function fallbackToDefaultTheme(): void
    {
        $defaultTheme = ThemeManager::DEFAULT_THEME;

        try {
            $this->themeManager->setTheme($defaultTheme);
            $this->currentTheme = $defaultTheme;
            $this->themeData = $this->themeManager->getThemeData($defaultTheme) ?? [];
            logs('templates')->warning("Fallback to default theme '{$defaultTheme}' due to invalid current theme.");
        } catch (Throwable $e) {
            throw new RuntimeException("Default theme '{$defaultTheme}' is not available. " . $e->getMessage());
        }
    }

    public function resolveViewReplacement(string $viewPath): string
    {
        return $this->searchReplacementForInterface($viewPath);
    }

    protected function searchReplacementForInterface(string $interfacePath): string
    {
        $replacements = $this->themeData['replacements'] ?? [];
        if (isset($replacements[$interfacePath])) {
            return $replacements[$interfacePath];
        }

        $moduleReplacements = $this->themeData['module_replacements'] ?? [];
        foreach ($moduleReplacements as $pattern => $replacement) {
            // A theme's pattern is untrusted text: a broken one is skipped, never a page error.
            if (@preg_match((string) $pattern, $interfacePath) === 1) {
                $replaced = @preg_replace((string) $pattern, (string) $replacement, $interfacePath);

                if (is_string($replaced)) {
                    return $replaced;
                }
            }
        }

        $wildcardReplacements = $this->themeData['wildcard_replacements'] ?? [];
        foreach ($wildcardReplacements as $pattern => $replacement) {
            if (fnmatch($pattern, $interfacePath)) {
                return str_replace('*', basename($interfacePath), $replacement);
            }
        }

        return $interfacePath;
    }

    protected function resolveTemplatePath(string $path): string
    {
        return str_replace(['.blade.php', '/'], ['', '.'], $path);
    }
}
