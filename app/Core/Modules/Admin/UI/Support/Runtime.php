<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

/**
 * Admin UI runtime switch via config('admin.ui_runtime'): new (strict), dual (unknown components degrade), legacy (escape hatch for module packages; the core is always new).
 * The config() helper is guarded so this stays unit-testable without an app bootstrap.
 */
final class Runtime
{
    public const LEGACY = 'legacy';
    public const DUAL = 'dual';
    public const NEW = 'new';

    /**
     * @return 'legacy'|'dual'|'new'
     */
    public static function mode(): string
    {
        $mode = self::NEW;

        if (function_exists('config')) {
            $configured = config('admin.ui_runtime', self::NEW);
            if (is_string($configured) && $configured !== '') {
                $mode = strtolower($configured);
            }
        }

        return match ($mode) {
            self::DUAL => self::DUAL,
            self::LEGACY => self::LEGACY,
            default => self::NEW,
        };
    }

    public static function isNew(): bool
    {
        return self::mode() === self::NEW;
    }

    public static function isDual(): bool
    {
        return self::mode() === self::DUAL;
    }

    public static function isLegacy(): bool
    {
        return self::mode() === self::LEGACY;
    }
}
