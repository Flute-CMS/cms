<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Support;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\Theme\ThemeManager;
use Throwable;

/**
 * Resolves the Theme for a machine key; a miss falls back to a transient Theme, and the gate uses admin.boss either way.
 */
final class ThemeRecordResolver
{
    /**
     * Trusted-key resolver: the key comes from PageContext input only.
     */
    public static function resolve(?string $key): ?Theme
    {
        $key = (string) $key;
        if ($key === '') {
            return null;
        }

        try {
            return app(ThemeManager::class)->getTheme($key);
        } catch (Throwable) {
            $theme = new Theme();
            $theme->key = $key;

            return $theme;
        }
    }
}
