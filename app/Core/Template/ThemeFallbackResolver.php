<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

class ThemeFallbackResolver
{
    protected static array $themeCache = [];

    public static function getParentTheme(string $theme, string $basePath = ''): ?string
    {
        $cacheKey = 'parent:' . hash('xxh64', $theme . ':' . $basePath);

        if (array_key_exists($cacheKey, self::$themeCache)) {
            return self::$themeCache[$cacheKey];
        }

        $fullBasePath = $basePath ?: BASE_PATH . 'app/';
        $themeConfigPath = $fullBasePath . "Themes/{$theme}/theme.json";

        if (!file_exists($themeConfigPath)) {
            self::$themeCache[$cacheKey] = null;

            return null;
        }

        $json = file_get_contents($themeConfigPath);
        $config = $json === false ? null : json_decode($json, true);
        $parent = is_array($config) ? $config['extends'] ?? $config['parent'] ?? null : null;
        $parent = is_string($parent) && $parent !== '' ? $parent : null;

        self::$themeCache[$cacheKey] = $parent;

        return $parent;
    }

    public static function getThemeHierarchy(
        string $theme,
        string $standardTheme = 'standard',
        string $basePath = '',
    ): array {
        $hierarchy = [$theme];
        $visited = [$theme];

        $currentTheme = $theme;
        while ($parent = self::getParentTheme($currentTheme, $basePath)) {
            if (in_array($parent, $visited)) {
                break; // Prevent circular dependencies
            }

            $hierarchy[] = $parent;
            $visited[] = $parent;
            $currentTheme = $parent;
        }

        // Always add standard theme as final fallback
        if (!in_array($standardTheme, $hierarchy)) {
            $hierarchy[] = $standardTheme;
        }

        return $hierarchy;
    }

    public static function clearCache(): void
    {
        self::$themeCache = [];
    }
}
