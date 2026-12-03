<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use Flute\Core\Cache\DiskGuard;
use Throwable;

/**
 * Stale-while-revalidate side of {@see \Flute\Core\Cache\AbstractCacheDriver}:
 * writing the secondary (stale) pool and recomputing entries in the background.
 */
trait ManagesStaleCache
{
    /**
     * Revalidate a cache key in the background (called by SWR queue).
     */
    protected function revalidate(string $key, callable $callback, int $ttl = 0, array $tags = []): void
    {
        try {
            $item = $this->cache->getItem($key);
            if ($item->isHit()) {
                return;
            }

            $value = $callback();

            $this->set($key, $value, $ttl, $tags);
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning($e);
            }
        }
    }

    /**
     * Save a value to the stale cache (if configured).
     *
     * Skipped for short-lived entries (SWR fallback value is worthless below
     * stale_min_ttl), oversized strings (stale_max_bytes) and when the disk is
     * under pressure (min_free_mb via DiskGuard) — every skipped write halves
     * the on-disk footprint of that key.
     */
    protected function saveToStale(string $key, mixed $value, int $ttl = 0, array $tags = []): void
    {
        if (!$this->staleCache) {
            return;
        }

        $minTtl = (int) ( $this->config['stale_min_ttl'] ?? 60 );
        if ($ttl > 0 && $ttl < $minTtl) {
            return;
        }

        $maxBytes = (int) ( $this->config['stale_max_bytes'] ?? 1048576 );
        if ($maxBytes > 0 && is_string($value) && strlen($value) > $maxBytes) {
            return;
        }

        if (DiskGuard::isLow(
            (string) ( $this->config['stale_directory'] ?? '' ),
            (int) ( $this->config['min_free_mb'] ?? 500 ),
        )) {
            return;
        }

        try {
            $item = $this->staleCache->getItem($key);
            $item->set($value);
            $item->expiresAfter($this->resolveStaleTtl($ttl));
            $this->tagItem($item, $tags, $key);
            $this->staleCache->save($item);
        } catch (Throwable $e) {
            $this->logger->debug('Failed to save stale cache item', [
                'key_hash' => hash('sha256', $key),
                'exception' => $e,
            ]);
        }
    }

    protected function resolveStaleTtl(int $ttl): int
    {
        if ($ttl <= 0) {
            return $this->staleTtl;
        }

        return min(max($ttl, $this->staleTtl), $this->staleTtl * 3);
    }
}
