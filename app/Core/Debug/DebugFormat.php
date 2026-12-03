<?php

declare(strict_types = 1);

namespace Flute\Core\Debug;

/**
 * Human-friendly formatting for profiler / exception UI (paths, times, tokens, URLs).
 */
final class DebugFormat
{
    public static function shortToken(string $token, int $keep = 8): string
    {
        $token = trim($token);
        if ($token === '' || strlen($token) <= $keep) {
            return $token;
        }

        return substr($token, 0, $keep);
    }

    public static function shortUrl(string $url, int $max = 72): string
    {
        $url = trim($url);
        if ($url === '') {
            return '/';
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return self::ellipsis($url, $max);
        }

        $path = (string) ( $parts['path'] ?? '/' );
        if ($path === '') {
            $path = '/';
        }
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        $display = $path . $query;

        return self::ellipsis($display, $max);
    }

    public static function relativeTime(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return '—';
        }

        $diff = time() - $timestamp;
        if ($diff < 0) {
            return date('M j, H:i', $timestamp);
        }
        if ($diff < 10) {
            return 'just now';
        }
        if ($diff < 60) {
            return $diff . 's ago';
        }
        if ($diff < 3600) {
            return (int) floor($diff / 60) . 'm ago';
        }
        if ($diff < 86400) {
            return (int) floor($diff / 3600) . 'h ago';
        }
        if ($diff < ( 86400 * 7 )) {
            return (int) floor($diff / 86400) . 'd ago';
        }

        return date('M j, Y', $timestamp);
    }

    public static function absoluteTime(int $timestamp): string
    {
        return $timestamp > 0 ? date('Y-m-d H:i:s', $timestamp) : '';
    }

    public static function shortPath(string $path, int $line = 0, int $segments = 3): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return $line > 0 ? 'internal:' . $line : 'internal';
        }

        $parts = array_values(array_filter(explode('/', $path), static fn(string $p): bool => $p !== ''));
        if (count($parts) > $segments) {
            $path = '…/' . implode('/', array_slice($parts, -$segments));
        }

        return $line > 0 ? $path . ':' . $line : $path;
    }

    public static function shortClass(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    private static function ellipsis(string $value, int $max): string
    {
        if ($max < 8 || strlen($value) <= $max) {
            return $value;
        }

        $keep = (int) floor(( $max - 1 ) / 2);

        return substr($value, 0, $keep) . '…' . substr($value, -$keep);
    }
}
