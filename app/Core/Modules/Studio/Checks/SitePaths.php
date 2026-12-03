<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * A `/{slug}` section fallback matches any path, so it only counts for a real or drafted slug.
 */
final class SitePaths
{
    public const FALLBACK = 'sections.fallback';

    /**
     * @param list<string> $slugs published slugs and the slugs of drafts
     * @return \Closure(string): bool
     * @mago-ignore analysis:non-existent-class-like,non-existent-class,impossible-assignment,mixed-assignment — Symfony Routing sits outside the analysed sources
     */
    public static function routes(RouteCollection $routes, array $slugs, string $public): \Closure
    {
        $matcher = new UrlMatcher($routes, new RequestContext('', 'GET'));
        $files = self::files($public, '');

        return static function (string $path) use ($matcher, $slugs, $files): bool {
            if ($path !== '/' && is_file((string) $files($path))) {
                return true;
            }

            try {
                $match = $matcher->match($path);
            } catch (\Throwable) {
                return false;
            }

            return ( $match['_route'] ?? '' ) !== self::FALLBACK || in_array($match['slug'] ?? '', $slugs, true);
        };
    }

    /**
     * The local file behind an image URL (relative, or absolute on this host); null otherwise.
     * @return \Closure(string): ?string
     */
    public static function files(string $public, string $host): \Closure
    {
        return static function (string $url) use ($public, $host): ?string {
            $parts = parse_url(trim($url));
            $path = is_array($parts) ? $parts['path'] ?? '' : '';

            if ($path === '' || isset($parts['host']) && strcasecmp($parts['host'], $host) !== 0) {
                return null;
            }

            $root = realpath($public);
            $file = realpath($public . '/' . ltrim(rawurldecode($path), '/'));

            return $root !== false && $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
                ? $file
                : null;
        };
    }
}
