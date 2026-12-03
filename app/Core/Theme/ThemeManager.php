<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\Theme\Concerns\ManagesThemeColors;
use Flute\Core\Theme\Concerns\SyncsThemesWithDatabase;
use Flute\Core\Theme\Events\ThemeChangedEvent;
use Flute\Core\Theme\Events\ThemesInitialized;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

class ThemeManager
{
    use ManagesThemeColors;
    use SyncsThemesWithDatabase;

    public const ACTIVE = 'active';

    public const DISABLED = 'disabled';

    public const NOTINSTALLED = 'notinstalled';

    public const DEFAULT_THEME = 'standard';

    /**
     * Theme-API version the core provides; a theme without "api_version" in theme.json is assumed v1.
     */
    public const THEME_API_VERSION = 1;

    protected const CACHE_TIME = 60 * 60;

    protected const FALLBACK_WARNING_CACHE_KEY = 'flute.themes.fallback_warning_logged';

    protected const FALLBACK_WARNING_TTL = 3600;

    protected static bool $fallbackWarningLogged = false;

    public bool $isSafeLoading = false;

    public Collection $installedThemes;

    public Collection $notInstalledThemes;

    public Collection $disabledThemes;

    protected Collection $themes;

    protected string $themesPath;

    protected bool $performance;

    protected array $allThemes = [];

    protected array $themesData = [];

    protected array $allThemesKeys = [];

    protected ?string $currentTheme = null;

    protected bool $initialized = false;

    protected bool $isInitializing = false;

    public function __construct()
    {
        $this->themesPath = path('app/Themes');
        $this->performance = (bool) is_performance();

        $this->themes = collect();
        $this->disabledThemes = collect();
        $this->notInstalledThemes = collect();
        $this->installedThemes = collect();
    }

    public function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->isInitializing = true;

        $this->syncThemesWithDatabase();

        $preview = ThemePreview::resolve(
            (string) $this->currentTheme,
            fn(string $key): bool => isset($this->themesData[$key]),
            fn(string $key): bool => $this->installedThemes->has($key) || $this->disabledThemes->has($key),
        );

        if ($preview !== null) {
            $this->currentTheme = $preview;
        }

        $this->checkThemeApiCompatibility();

        events()->dispatch(new ThemesInitialized($this), ThemesInitialized::NAME);

        $this->initialized = true;

        $this->isInitializing = false;
    }

    /**
     * @throws RuntimeException
     */
    public function getThemeSettings(string $themeName): array
    {
        $this->initialize();

        return $this->getThemeData($themeName)['settings'] ?? [];
    }

    /**
     * @throws RuntimeException
     */
    public function getThemeInfo(): Theme
    {
        $this->initialize();

        return $this->getTheme($this->getCurrentTheme());
    }

    public function getCurrentTheme(): string
    {
        $this->initialize();

        if (!isset($this->currentTheme)) {
            $this->fallbackToDefaultTheme();
        }

        return $this->currentTheme;
    }

    public function getInstalledThemes(): Collection
    {
        $this->initialize();

        return $this->installedThemes;
    }

    /**
     * Reuses the array-hydrated rows snapshot from getAssocThemes() — raw ORM
     * entities must never be serialized into the cache (schema changes would
     * break unserialize).
     */
    public function getAllThemes(): array
    {
        if (empty($this->allThemes)) {
            $this->allThemes = array_values($this->getAssocThemes());
        }

        return $this->allThemes;
    }

    /**
     * @throws RuntimeException
     */
    public function checkTheme(string $themeName): void
    {
        $theme = $this->getTheme($themeName);
        if ($theme->status !== self::ACTIVE) {
            throw new RuntimeException("The theme '{$themeName}' is not installed or not active.");
        }
    }

    public function setTheme(string $themeKey): void
    {
        $this->currentTheme = $themeKey;

        if (!$this->isInitializing) {
            events()->dispatch(new ThemeChangedEvent($themeKey), ThemeChangedEvent::NAME);
        }
    }

    public function getThemeData(string $themeName): ?array
    {
        if (isset($this->themesData[$themeName])) {
            return $this->themesData[$themeName];
        }

        return $this->themesData[$themeName] = $this->loadThemeJson($themeName);
    }

    /** The only colour scheme the current theme paints (`scheme` in its manifest or a parent's); null = both. */
    public function scheme(): ?string
    {
        $theme = $this->getCurrentTheme();
        $seen = [];

        while ($theme !== '' && !isset($seen[$theme])) {
            $seen[$theme] = true;
            $data = $this->getThemeData($theme) ?? [];
            $scheme = $data['scheme'] ?? null;

            if (in_array($scheme, ['light', 'dark'], true)) {
                return $scheme;
            }

            $parent = $data['extends'] ?? $data['parent'] ?? '';
            $theme = is_string($parent) ? $parent : '';
        }

        return null;
    }

    /**
     * A theme.json without "api_version" targets v1 for back-compatibility.
     */
    public function getThemeApiVersion(string $themeName): int
    {
        $data = $this->getThemeData($themeName);
        $declared = $data['api_version'] ?? null;

        if (is_int($declared)) {
            return $declared;
        }

        if (is_string($declared) && is_numeric($declared)) {
            return (int) $declared;
        }

        return 1;
    }

    public function isThemeApiCompatible(string $themeName): bool
    {
        return $this->getThemeApiVersion($themeName) <= self::THEME_API_VERSION;
    }

    /**
     * Logs a warning for a theme that targets a newer API than the core; the theme still loads.
     */
    protected function checkThemeApiCompatibility(): void
    {
        foreach (array_keys($this->themesData) as $themeName) {
            if ($this->isThemeApiCompatible($themeName)) {
                continue;
            }

            logs('templates')->warning(sprintf(
                'Theme "%s" targets theme-API v%d but this core provides v%d. '
                . 'Update Flute or the theme; some theme features may not work.',
                $themeName,
                $this->getThemeApiVersion($themeName),
                self::THEME_API_VERSION,
            ));
        }
    }

    public function loadAllThemesJson(): void
    {
        $this->themesData = (array) cache()->callback(
            ThemeCacheKeys::JSON_DATA,
            function () {
                $themeDirs = array_filter(
                    glob("{$this->themesPath}/*", GLOB_ONLYDIR) ?: [],
                    static fn($dir) => basename($dir) !== '.disabled',
                );

                foreach ($themeDirs as $dir) {
                    $themeName = basename($dir);
                    $this->getThemeData($themeName);
                }

                return $this->themesData;
            },
            self::CACHE_TIME,
        );
    }

    public function loadThemeJson(string $themeName): ?array
    {
        $themeJsonPath = "{$this->themesPath}/{$themeName}/theme.json";

        $json = is_readable($themeJsonPath) ? file_get_contents($themeJsonPath) : false;

        if ($json !== false) {
            $themeData = json_decode($json, true);

            if (is_array($themeData)) {
                $this->themesData[$themeName] = $themeData;

                return $themeData;
            }
            logs('templates')->error("Invalid JSON in theme.json for theme '{$themeName}': " . json_last_error_msg());
        } else {
            logs('templates')->error("theme.json not found or not readable for theme '{$themeName}'.");
        }

        return null;
    }

    /**
     * @throws RuntimeException
     */
    public function getTheme(string $themeName): Theme
    {
        if (isset($this->allThemesKeys[$themeName])) {
            return $this->allThemesKeys[$themeName];
        }

        $theme = Theme::query()->load('settings')->where(['key' => $themeName])->fetchOne();

        if (!$theme) {
            throw new RuntimeException("The theme '{$themeName}' does not exist.");
        }

        $this->allThemesKeys[$themeName] = $theme;

        return $theme;
    }

    public function reInitThemes(): void
    {
        $this->themesData = [];
        $this->loadAllThemesJson();
    }

    public function getThemeAttr(string $attr): string
    {
        return $this->getThemeData($this->getCurrentTheme())[$attr] ?? '';
    }

    public function fallbackToDefaultTheme(): void
    {
        if (!isset($this->currentTheme) || $this->currentTheme !== self::DEFAULT_THEME) {
            $this->logFallbackWarningOnce();

            if (isset($this->themesData[self::DEFAULT_THEME])) {
                $this->setTheme(self::DEFAULT_THEME);
                $this->isSafeLoading = true;
            } else {
                throw new RuntimeException("Default theme '" . self::DEFAULT_THEME . "' not found.");
            }
        }
    }

    protected function logFallbackWarningOnce(): void
    {
        if (self::$fallbackWarningLogged) {
            return;
        }

        self::$fallbackWarningLogged = true;

        try {
            if (cache()->get(self::FALLBACK_WARNING_CACHE_KEY)) {
                return;
            }

            cache()->set(self::FALLBACK_WARNING_CACHE_KEY, time(), self::FALLBACK_WARNING_TTL);
        } catch (Throwable $e) {
            logs('templates')->debug('Theme fallback warning throttle failed: ' . $e->getMessage());
        }

        logs('templates')->warning(
            'The theme was switched to "standard" to prevent interface errors. You need to change the theme manually!',
        );
    }
}
