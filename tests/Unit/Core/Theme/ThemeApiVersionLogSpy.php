<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

/**
 * Collects warnings from ThemeManager::checkThemeApiCompatibility() for ThemeApiVersionTest. Kept in its own file for the single-class-per-file lint.
 */
final class ThemeApiVersionLogSpy
{
    /** @var array<int, string> */
    public static array $warnings = [];
}
