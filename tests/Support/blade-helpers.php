<?php

declare(strict_types = 1);

/* __() and asset() fallbacks for bare-Blade kit render tests; no-ops once the app's helpers are loaded. */
if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return '/' . $path;
    }
}

if (!function_exists('__')) {
    function __(string $key, array|string $replacements = [], ?string $locale = null): string
    {
        return is_string($replacements) ? $replacements : $key;
    }
}
