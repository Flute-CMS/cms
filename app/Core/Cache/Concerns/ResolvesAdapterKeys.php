<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use ReflectionClass;
use Throwable;

/**
 * Adapter-specific cache key enumeration. Symfony cache adapters do not expose
 * key listing uniformly, so this concern dispatches per adapter type:
 * Filesystem (hashed, unsupported), Redis (SCAN/KEYS), and a generic fallback.
 */
trait ResolvesAdapterKeys
{
    /**
     * @return array Array of matching keys
     */
    public function getKeys(string $pattern): array
    {
        try {
            $this->logger->debug("Getting cache keys matching pattern: {$pattern}");

            // The public adapter is wrapped in TagAwareAdapter; key enumeration
            // needs the concrete inner adapter type.
            $adapter = $this->innerCache ?? $this->cache;

            if ($adapter instanceof \Symfony\Component\Cache\Adapter\FilesystemAdapter) {
                return $this->getKeysFromFilesystem($pattern);
            }

            if ($adapter instanceof \Symfony\Component\Cache\Adapter\RedisAdapter) {
                return $this->getKeysFromRedis($adapter, $pattern);
            }

            return $this->getKeysGeneric($adapter, $pattern);
        } catch (Throwable $e) {
            $this->logger->error('Error getting cache keys: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @return array Always returns empty array for filesystem adapter
     */
    protected function getKeysFromFilesystem(string $pattern): array
    {
        $this->logger->debug(
            'getKeys() is not supported for FilesystemAdapter (keys are hashed). '
            . "Pattern '{$pattern}' ignored. Use tagKey()/deleteByTag() for grouped cache invalidation.",
        );

        return [];
    }

    protected function getKeysFromRedis(object $adapter, string $pattern): array
    {
        try {
            $reflectionClass = new ReflectionClass($adapter);
            $redisProperty = $reflectionClass->getProperty('redis');
            $redis = $redisProperty->getValue($adapter);

            if (!is_object($redis)) {
                $this->logger->warning('Redis instance not found: ' . gettype($redis));

                return [];
            }

            // SCAN over KEYS: KEYS blocks Redis. Only phpredis takes the cursor by reference; other clients fall back to KEYS.
            if ($redis instanceof \Redis) {
                $keys = [];
                $iterator = null;

                do {
                    $result = $redis->scan($iterator, $pattern, 100);
                    if (is_array($result)) {
                        $keys = array_merge($keys, $result);
                    }
                } while ($iterator > 0);

                $this->logger->debug('Found ' . count($keys) . " keys matching pattern: {$pattern} (via SCAN)");

                return $keys;
            }

            // Fallback to KEYS only if SCAN is unavailable (e.g., Predis without scan).
            if (method_exists($redis, 'keys')) {
                $keys = $redis->keys($pattern);
                $this->logger->debug('Found ' . count($keys) . " keys matching pattern: {$pattern} (via KEYS)");

                return is_array($keys) ? $keys : [];
            }

            $this->logger->warning('Redis instance does not support scan or keys method: ' . $redis::class);

            return [];
        } catch (Throwable $e) {
            $this->logger->error('Error accessing Redis instance: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @return array Array of matching keys
     */
    protected function getKeysGeneric(object $adapter, string $pattern): array
    {
        $this->logger->warning(
            'Cannot get keys for adapter: '
            . get_class($adapter)
            . " with pattern: {$pattern}. Use tags for grouped invalidation.",
        );

        return [];
    }
}
