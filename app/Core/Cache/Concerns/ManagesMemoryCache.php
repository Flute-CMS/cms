<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

/**
 * In-process (L1) memory cache used by AbstractCacheDriver to short-circuit
 * repeated reads within a single request. Bounded by a FIFO max size and
 * supports optional per-entry TTL expiry.
 */
trait ManagesMemoryCache
{
    protected array $memoryCache = [];

    protected array $memoryCacheExpiresAt = [];

    protected int $memoryCacheMaxSize = 512;

    protected function memoryCacheHit(string $key, mixed &$value = null): bool
    {
        if (!array_key_exists($key, $this->memoryCache)) {
            return false;
        }

        $expiresAt = $this->memoryCacheExpiresAt[$key] ?? null;
        if ($expiresAt !== null && $expiresAt <= microtime(true)) {
            unset($this->memoryCache[$key], $this->memoryCacheExpiresAt[$key]);

            return false;
        }

        $value = $this->memoryCache[$key];

        return true;
    }

    protected function memoryCacheStore(string $key, mixed $value, int $ttl = 0): void
    {
        if (count($this->memoryCache) >= $this->memoryCacheMaxSize) {
            $oldestKey = array_key_first($this->memoryCache);
            if ($oldestKey !== null) {
                unset($this->memoryCache[$oldestKey], $this->memoryCacheExpiresAt[$oldestKey]);
            }
        }

        $this->memoryCache[$key] = $value;
        $this->memoryCacheExpiresAt[$key] = $ttl > 0 ? microtime(true) + $ttl : null;
    }
}
