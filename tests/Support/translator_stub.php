<?php

/**
 * Minimal __() stub for unit tests of translator-dependent helpers, without booting the app.
 * Echoes the key and every placeholder value, space-separated; a loaded real __() takes precedence.
 */

declare(strict_types = 1);

if (!function_exists('__')) {
    function __(string $key, array|string $replacements = [], ?string $locale = null): string
    {
        // Mirrors the real helper: a string argument is the fallback. Keep array|string: callers passing string defaults would get a TypeError.
        if (is_string($replacements)) {
            return $replacements !== '' ? $replacements : $key;
        }

        $out = $key;
        foreach ($replacements as $value) {
            $out .= ' ' . (string) $value;
        }

        return $out;
    }
}
