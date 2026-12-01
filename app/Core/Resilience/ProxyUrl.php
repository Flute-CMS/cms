<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

/**
 * Proxy address `scheme://[user[:pass]@]host[:port]` for outbound HTTP; a form shows it without the password.
 */
final class ProxyUrl
{
    private const SCHEMES = ['http', 'https', 'socks4', 'socks5', 'socks5h'];

    public static function valid(string $url): bool
    {
        $parts = parse_url(trim($url));

        return (
            is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), self::SCHEMES, true)
            && ( $parts['host'] ?? '' ) !== ''
            && in_array($parts['path'] ?? '', ['', '/'], true)
            && !isset($parts['query'])
            && !isset($parts['fragment'])
        );
    }

    public static function withoutPassword(string $url): string
    {
        $parts = parse_url(trim($url));

        return is_array($parts) && isset($parts['pass'], $parts['host']) ? self::build($parts, null) : trim($url);
    }

    /** A submitted address with the same user and host but no password keeps the stored password. */
    public static function keepPassword(string $submitted, string $stored): string
    {
        $submitted = trim($submitted);
        $new = parse_url($submitted);
        $old = parse_url(trim($stored));

        if (
            !is_array($new)
            || !is_array($old)
            || isset($new['pass'])
            || !isset($new['user'], $new['host'], $old['pass'])
            || ( $old['user'] ?? null ) !== $new['user']
            || ( $old['host'] ?? null ) !== $new['host']
        ) {
            return $submitted;
        }

        return self::build($new, $old['pass']);
    }

    /** @return array{proxy?: string} */
    public static function guzzle(?string $url): array
    {
        $url = trim((string) $url);

        return $url === '' ? [] : ['proxy' => $url];
    }

    /** @return array<int, string> */
    public static function curl(?string $url): array
    {
        $url = trim((string) $url);
        if ($url === '') {
            return [];
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['user'])) {
            return [CURLOPT_PROXY => $url];
        }

        return [
            CURLOPT_PROXYUSERPWD => $parts['user'] . ( empty($parts['pass']) ? '' : ':' . $parts['pass'] ),
            CURLOPT_PROXY => self::build(['user' => null] + $parts, null),
        ];
    }

    /** @param array<string, mixed> $parts */
    private static function build(array $parts, ?string $pass): string
    {
        $user = isset($parts['user']) ? (string) $parts['user'] : '';
        $auth = $user === '' ? '' : $user . ( $pass !== null && $pass !== '' ? ':' . $pass : '' ) . '@';
        $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $scheme . $auth . (string) ( $parts['host'] ?? '' ) . $port;
    }
}
