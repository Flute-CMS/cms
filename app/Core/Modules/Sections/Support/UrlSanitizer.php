<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

final class UrlSanitizer
{
    /**
     * Allowlist: absolute http/https and internal paths with leading `/`.
     * Scheme is normalized (control/whitespace stripped BEFORE check), which
     * rejects `JaVaScRiPt:`, `java\tscript:`, `data:`, `//host`.
     *
     * @return string|null null = invalid URL
     */
    public static function sanitize(string $url): ?string
    {
        $url = (string) preg_replace('/[\x00-\x20\x7F]/u', '', $url);
        if ($url === '') {
            return null;
        }
        // Browsers read `/\host` as protocol-relative `//host`.
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return $url;
        }
        if (preg_match('~^([a-z][a-z0-9+.\-]*):~i', $url, $m) === 1) {
            return in_array(strtolower($m[1]), ['http', 'https'], true) ? $url : null;
        }

        return null;
    }
}
