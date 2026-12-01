<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Exception;
use Flute\Core\Database\Entities\Theme;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Template\ThemeFallbackResolver;
use Flute\Core\Theme\Events\ThemeActivated;
use Flute\Core\Theme\Events\ThemeInstalled;
use Flute\Core\Theme\Events\ThemeUninstalled;
use Throwable;

class ThemeActions
{
    protected ThemeManager $themeManager;

    public function __construct(ThemeManager $themeManager)
    {
        $this->themeManager = $themeManager;
    }

    /**
     * @throws Exception|Throwable if the theme is already active
     */
    public function activateTheme(string $themeName): void
    {
        $this->validateThemeName($themeName);
        $this->themeManager->getTheme($themeName);

        $this->validateThemeStatus($themeName);
        $this->validateParent($themeName);

        if (!$this->themeManager->isSafeLoading && $this->themeManager->getCurrentTheme() === $themeName) {
            throw new Exception("The theme '{$themeName}' is already active.");
        }

        $previous = $this->liveTheme();

        // A listener that stops the switch must find the site as it was, not with every theme switched off.
        $event = new ThemeActivated($themeName, $previous);
        events()->dispatch($event, ThemeActivated::NAME);

        if ($event->isPropagationStopped()) {
            return;
        }

        foreach ($this->themeManager->getInstalledThemes() as $theme) {
            if ($theme instanceof Theme && $theme->key !== $themeName) {
                $this->updateThemeStatus($theme->key, ThemeManager::DISABLED);
            }
        }

        template()->getTemplateAssets()->clearStyleCache();

        $this->updateThemeStatus($themeName, ThemeManager::ACTIVE);

        $this->clearThemeRelatedCaches();
        ( new ThemeHealth() )->arm($previous, $themeName);
        WorkerRuntime::restartAll();
    }

    public function installTheme(string $themeName): void
    {
        $this->validateThemeName($themeName);
        $this->validateParent($themeName);

        $event = new ThemeInstalled($themeName);
        events()->dispatch($event, ThemeInstalled::NAME);

        if ($event->isPropagationStopped()) {
            return;
        }

        template()->getTemplateAssets()->clearStyleCache();

        $previous = $this->liveTheme();
        $switch = new ThemeActivated($themeName, $previous);
        events()->dispatch($switch, ThemeActivated::NAME);

        if ($switch->isPropagationStopped()) {
            return;
        }

        $this->updateThemeStatus($themeName, ThemeManager::ACTIVE);
        $this->themeManager->installedThemes->put($themeName, $this->themeManager->getTheme($themeName));

        $this->clearThemeRelatedCaches();
        ( new ThemeHealth() )->arm($previous, $themeName);
        WorkerRuntime::restartAll();
    }

    /** The theme visitors get right now — the row, not what this request may be previewing. */
    private function liveTheme(): string
    {
        foreach ($this->themeManager->getInstalledThemes() as $theme) {
            if ($theme instanceof Theme && $theme->status === ThemeManager::ACTIVE) {
                return $theme->key;
            }
        }

        return ThemeManager::DEFAULT_THEME;
    }

    public function disableTheme(string $themeName): void
    {
        $this->validateThemeName($themeName);
        $this->themeManager->getTheme($themeName);

        $this->updateThemeStatus($themeName, ThemeManager::DISABLED);

        $this->clearThemeRelatedCaches();
        WorkerRuntime::restartAll();
    }

    public function uninstallTheme(string $themeName): void
    {
        $this->validateThemeName($themeName);
        $this->themeManager->getTheme($themeName);

        if ($this->isLastActiveTheme($themeName)) {
            throw new Exception('Cannot uninstall the last active theme.');
        }

        $event = new ThemeUninstalled($themeName);
        events()->dispatch($event, ThemeUninstalled::NAME);

        if ($event->isPropagationStopped()) {
            return;
        }

        $this->themeManager->installedThemes->forget($themeName);

        if ($this->themeManager->getCurrentTheme() === $themeName) {
            $this->themeManager->fallbackToDefaultTheme();
        }

        $theme = $this->themeManager->getTheme($themeName);
        transaction($theme, 'delete')->run();

        fs()->remove(BASE_PATH . 'app/Themes/' . $themeName);

        $this->clearThemeRelatedCaches();
        WorkerRuntime::restartAll();
    }

    protected function clearThemeRelatedCaches(): void
    {
        ThemeCacheKeys::flushAll();
    }

    private function validateThemeName(string $themeName): void
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $themeName)) {
            throw new Exception("Invalid theme name '{$themeName}'.");
        }
    }

    /**
     * @throws Throwable
     */
    protected function updateThemeStatus(string $themeName, string $status): void
    {
        if ($status === ThemeManager::ACTIVE) {
            $currentTheme = $this->themeManager->getCurrentTheme();
            if ($currentTheme !== $themeName) {
                $themePast = $this->themeManager->getTheme($currentTheme);
                if ($themePast->status !== ThemeManager::DISABLED) {
                    $themePast->status = ThemeManager::DISABLED;
                    transaction($themePast)->run();
                }
            }
        }

        $theme = $this->themeManager->getTheme($themeName);
        if ($theme->status === $status) {
            return;
        }

        $theme->status = $status;
        transaction($theme)->run();
    }

    /**
     * @throws Exception the styles of a theme import its parent's: without them every page of the site fails
     */
    private function validateParent(string $themeName): void
    {
        foreach (ThemeFallbackResolver::getThemeHierarchy($themeName, ThemeManager::DEFAULT_THEME) as $parent) {
            if (!is_file(path('app/Themes/' . $parent . '/theme.json'))) {
                throw new Exception(__('def.theme_parent_missing', ['theme' => $themeName, 'parent' => $parent]));
            }
        }
    }

    /**
     * @throws Exception if the theme is not installed or not activated
     */
    private function validateThemeStatus(string $themeName): void
    {
        // Theme rows are created lazily by the manager's first sync; run it
        // (idempotent) before deciding the theme is missing — on a fresh
        // database the row does not exist until the sync has happened.
        $this->themeManager->initialize();

        $theme = Theme::findOne(['key' => $themeName]);

        if ($theme === null || $theme->status === ThemeManager::NOTINSTALLED) {
            throw new Exception(sprintf('Theme %s is not installed.', $themeName));
        }
    }

    private function isLastActiveTheme(string $themeName): bool
    {
        $activeThemes = $this->themeManager->getInstalledThemes();

        return $activeThemes->count() === 1 && $activeThemes->has($themeName);
    }
}
