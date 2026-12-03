<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Debug\RuntimeMetrics;
use Flute\Core\Services\FileLockService;
use Psr\Cache\InvalidArgumentException;
use Throwable;

/**
 * Read-through caching: the value on a hit, the callback on a miss, one computation at a time per key.
 */
trait RunsCacheCallbacks
{
    /**
     * Execute callback and save result in cache if key doesn't exist.
     * Uses file locking to prevent cache stampede (thundering herd).
     * When stale cache is available and app is in production mode,
     * serves stale data immediately and queues background revalidation.
     *
     * @param array<int,string> $tags tags for grouped invalidation via deleteByTag()
     * @throws InvalidArgumentException
     * @return mixed
     */
    public function callback(string $key, callable $callback, int $ttl = 0, array $tags = []): mixed
    {
        $this->noteBootRead($key);

        if ($this->memoryCacheHit($key, $value)) {
            RuntimeMetrics::cacheHit();

            return $value;
        }

        $item = $this->cache->getItem($key);
        if ($item->isHit()) {
            RuntimeMetrics::cacheHit();
            $value = $item->get();
            $this->memoryCacheStore($key, $value);

            return $value;
        }

        if ($this->staleCache) {
            $staleItem = $this->staleCache->getItem($key);
            if ($staleItem->isHit() && function_exists('is_debug') && !is_debug()) {
                RuntimeMetrics::cacheHit();
                $value = $staleItem->get();
                $this->memoryCacheStore($key, $value);

                SWRQueue::queue('cache.revalidate.' . md5($key), function () use ($key, $callback, $ttl, $tags): void {
                    $this->revalidate($key, $callback, $ttl, $tags);
                });

                return $value;
            }
        }

        $lockDir = FileLockService::directory();
        $lockFile = $lockDir . '/' . md5($key) . '.lock';

        // Losers of the race wait (bounded) for the winner instead of all computing at
        // once; once they get the lock the double-checked read below returns the winner's
        // value. Stale values were already served above, so only a timeout computes.
        $lockHandle = FileLockService::acquireLockWithWait($lockFile, self::STAMPEDE_WAIT_SECONDS);

        if ($lockHandle !== false) {
            try {
                $item = $this->cache->getItem($key);
                if ($item->isHit()) {
                    RuntimeMetrics::cacheHit();
                    $value = $item->get();
                    $this->memoryCacheStore($key, $value);

                    return $value;
                }

                RuntimeMetrics::cacheMiss();

                try {
                    $value = $callback();
                } catch (\Throwable $e) {
                    if ($this->staleCache) {
                        $staleItem = $this->staleCache->getItem($key);
                        if ($staleItem->isHit()) {
                            $value = $staleItem->get();
                            $this->memoryCacheStore($key, $value);

                            return $value;
                        }
                    }

                    throw $e;
                }

                $this->set($key, $value, $ttl, $tags);

                return $value;
            } finally {
                FileLockService::releaseLock($lockHandle);
            }
        }

        $item = $this->cache->getItem($key);
        if ($item->isHit()) {
            RuntimeMetrics::cacheHit();
            $value = $item->get();
            $this->memoryCacheStore($key, $value);

            return $value;
        }

        RuntimeMetrics::cacheMiss();

        try {
            $value = $callback();
        } catch (\Throwable $e) {
            if ($this->staleCache) {
                $staleItem = $this->staleCache->getItem($key);
                if ($staleItem->isHit()) {
                    $value = $staleItem->get();
                    $this->memoryCacheStore($key, $value);

                    return $value;
                }
            }

            throw $e;
        }

        $this->set($key, $value, $ttl, $tags);

        return $value;
    }
}
