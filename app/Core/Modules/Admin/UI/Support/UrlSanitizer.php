<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use InvalidArgumentException;

/**
 * Centralized URL sanitization for the new Admin UI runtime.
 *
 * Action URLs, redirect targets and surface fragment endpoints may originate
 * from user-controlled data. Any scheme that can execute script in a browser
 * context must be rejected before the URL is ever emitted into markup or a
 * client-side navigation header (HX-Redirect / HX-Location).
 */
final class UrlSanitizer
{
    private const DANGEROUS_SCHEMES = ['javascript', 'data', 'vbscript', 'file'];

    /**
     * Validate a URL and return it untouched, or throw if it is unsafe.
     *
     * Accepts relative paths (/admin/users/1), protocol-relative (//host),
     * and http(s)/mailto absolute URLs.
     */
    public static function sanitize(string $url): string
    {
        $candidate = trim($url);

        if ($candidate === '') {
            throw new InvalidArgumentException('Empty URL is not allowed.');
        }

        // Strip control characters (including embedded NUL / newline obfuscation).
        $normalized = preg_replace('/[\x00-\x1F\x7F]+/u', '', $candidate) ?? '';

        if ($normalized !== $candidate) {
            throw new InvalidArgumentException('URL contains control characters.');
        }

        $scheme = self::extractScheme($normalized);

        if ($scheme !== null && in_array($scheme, self::DANGEROUS_SCHEMES, true)) {
            throw new InvalidArgumentException(sprintf('Unsafe URL scheme: %s.', $scheme));
        }

        return $normalized;
    }

    /**
     * Non-throwing variant: returns null when the URL is unsafe.
     */
    public static function clean(string $url): ?string
    {
        try {
            return self::sanitize($url);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public static function isSafe(string $url): bool
    {
        return self::clean($url) !== null;
    }

    /**
     * Returns null for relative / protocol-relative URLs that carry no scheme.
     */
    private static function extractScheme(string $url): ?string
    {
        if (str_starts_with($url, '//')) {
            return null;
        }

        if (preg_match('/^\s*([a-z][a-z0-9+.\-]*)\s*:/i', $url, $m) === 1) {
            return strtolower($m[1]);
        }

        return null;
    }
}
