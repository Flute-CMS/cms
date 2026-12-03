<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Listeners\RedirectsListener;

final class RedirectChain
{
    /** Addresses the core redirects on its own, before any rule of the admin. */
    public const BUILT_IN = ['/home' => '/', '/admin/dashboard' => '/admin'];

    private const MAX_HOPS = 10;

    /**
     * @param array<string, string> $targets decoded from => to
     */
    public static function loops(string $from, string $to, array $targets): bool
    {
        $targets += self::BUILT_IN;
        $cursor = self::address($to);
        $seen = [];

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $path = explode('?', $cursor, 2)[0];

            // A rule written as a bare path answers that path with any query.
            if ($cursor === $from || $path === $from) {
                return true;
            }

            $next = $targets[$cursor] ?? $targets[$path] ?? null;

            if ($next === null || isset($seen[$cursor])) {
                return false;
            }

            $seen[$cursor] = true;
            $cursor = self::address($next);
        }

        return false;
    }

    /** The address a rule is matched by; a full URL of this very site is its path. */
    private static function address(string $url): string
    {
        $target = parse_url($url);

        if (isset($target['host']) && self::isThisSite($target)) {
            $url = ( $target['path'] ?? '/' ) . ( isset($target['query']) ? '?' . $target['query'] : '' );
        }

        return RedirectsListener::decoded(explode('#', $url, 2)[0]);
    }

    /** @param array<string, mixed> $target */
    private static function isThisSite(array $target): bool
    {
        $site = parse_url((string) config('app.url'));

        return (
            strcasecmp((string) $target['host'], (string) ( $site['host'] ?? '' )) === 0
            && ( $target['port'] ?? null ) === ( $site['port'] ?? null )
        );
    }
}
