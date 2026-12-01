<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

/**
 * Where to go back to after a flow that leaves the page (linking a social account); only a path of this site is kept.
 */
final class LocalReturn
{
    public const SESSION = 'flute.return';

    /** The path (with its query) to go back to, or null when it is not one of this site. */
    public static function sanitize(mixed $value, ?string $host = null): ?string
    {
        if (
            !is_string($value)
            || $value === ''
            || strlen($value) > 2000
            || preg_match('/[\x00-\x1F\x7F\\\\]/', $value) === 1
        ) {
            return null;
        }
        if (str_starts_with($value, '/')) {
            return str_starts_with($value, '//') ? null : $value;
        }
        $parts = parse_url($value);
        $host ??= request()->getHost();
        if (
            !is_array($parts)
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || strcasecmp((string) ( $parts['host'] ?? '' ), $host) !== 0
            || isset($parts['user'])
        ) {
            return null;
        }

        return ( $parts['path'] ?? '/' ) . ( isset($parts['query']) ? '?' . $parts['query'] : '' );
    }

    /** Keeps the place for the end of the flow; anything not of this site is dropped silently. */
    public static function remember(mixed $value): void
    {
        $path = self::sanitize($value);
        if ($path !== null) {
            session()->set(self::SESSION, $path);
        }
    }

    /** The kept place, once. */
    public static function pull(): ?string
    {
        $path = self::sanitize(session()->get(self::SESSION));
        session()->remove(self::SESSION);

        return $path;
    }
}
