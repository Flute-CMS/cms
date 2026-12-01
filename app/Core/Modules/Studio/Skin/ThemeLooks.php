<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Theme\Events\ThemeActivated;
use Flute\Core\Theme\ThemeManager;

/**
 * A theme that ships its own base look shows that look when it is switched on, whatever colours the site wore under
 * the previous one; the previous look waits for its theme to come back. Themes without a base of their own share one.
 */
final class ThemeLooks
{
    public function __construct(
        private readonly SiteLayers $layers,
        private readonly ThemeManager $themes,
        private readonly ?string $root = null,
    ) {
    }

    public function onActivated(ThemeActivated $event): void
    {
        if ($event->isPropagationStopped() || $event->getPrevious() === null) {
            return;
        }

        $this->layers->swap('theme', $this->owner($event->getPrevious()), $this->owner($event->getTheme()));

        if (function_exists('cache')) {
            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);
        }
    }

    /** The nearest theme along `extends` that declares the default preset. */
    private function owner(string $theme): string
    {
        $seen = [];

        while ($theme !== '' && !isset($seen[$theme])) {
            $seen[$theme] = true;

            if ($this->declares($theme)) {
                return $theme;
            }

            $parent = $this->themes->getThemeData($theme)['extends'] ?? '';
            $theme = is_string($parent) ? $parent : '';
        }

        return ThemeManager::DEFAULT_THEME;
    }

    private function declares(string $theme): bool
    {
        $directory = ( $this->root ?? path('app/Themes') ) . '/' . $theme . '/' . PresetRegistry::THEME_DIRECTORY;

        foreach (glob($directory . '/*.json') ?: [] as $file) {
            $preset = json_decode((string) file_get_contents($file), true);

            if (is_array($preset) && ( $preset['key'] ?? null ) === PresetRegistry::FALLBACK) {
                return true;
            }
        }

        return false;
    }
}
