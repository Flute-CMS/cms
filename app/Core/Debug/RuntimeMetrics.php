<?php

declare(strict_types = 1);

namespace Flute\Core\Debug;

/**
 * Per-request runtime metrics for the dev debug bar.
 * Counters are bumped unconditionally (free, no is_debug() ordering hazard). Per-request only because PHP-FPM resets statics; not safe under Swoole or RoadRunner.
 */
final class RuntimeMetrics
{
    public static int $cacheHits = 0;
    public static int $cacheMisses = 0;
    public static int $cacheWrites = 0;

    public static function cacheHit(): void
    {
        self::$cacheHits++;
    }

    public static function cacheMiss(): void
    {
        self::$cacheMisses++;
    }

    public static function cacheWrite(): void
    {
        self::$cacheWrites++;
    }

    /**
     * Point-in-time runtime stats. Call once per request, not in a loop.
     *
     * @param int $responseBytes response body size if known (0 = unknown)
     * @return array<string,int|float>
     */
    public static function snapshot(int $responseBytes = 0): array
    {
        $gc = function_exists('gc_status') ? @gc_status() : [];

        return [
            'cache_hits' => self::$cacheHits,
            'cache_misses' => self::$cacheMisses,
            'cache_writes' => self::$cacheWrites,
            'files' => count(get_included_files()),
            'classes' => count(get_declared_classes()),
            'mem_peak' => memory_get_peak_usage(true),
            'mem_current' => memory_get_usage(true),
            'mem_limit' => self::memoryLimitBytes(),
            'gc_runs' => (int) ( $gc['runs'] ?? 0 ),
            'gc_collected' => (int) ( $gc['collected'] ?? 0 ),
            'opcache_hit_rate' => self::opcacheHitRate(),
            'response_bytes' => max(0, $responseBytes),
        ];
    }

    /**
     * Process-wide opcache hit rate (%), or -1 when unavailable/disabled.
     * NOTE: this is cumulative since the FPM worker started, not per-request.
     */
    private static function opcacheHitRate(): float
    {
        if (!function_exists('opcache_get_status')) {
            return -1.0;
        }

        $status = @opcache_get_status(false);
        if (is_array($status) && isset($status['opcache_statistics']['opcache_hit_rate'])) {
            return round((float) $status['opcache_statistics']['opcache_hit_rate'], 1);
        }

        return -1.0;
    }

    /** Resolve the PHP memory_limit to bytes (-1 = unlimited). */
    public static function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return -1;
        }

        $unit = strtolower($raw[strlen($raw) - 1]);
        $value = (int) $raw;

        return match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
