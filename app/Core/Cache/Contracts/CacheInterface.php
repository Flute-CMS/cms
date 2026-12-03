<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Contracts;

interface CacheInterface
{
    /**
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null);

    /**
     * @param mixed $value
     * @param array<int,string> $tags tags for grouped invalidation via deleteByTag()
     */
    public function set(string $key, $value, int $ttl = 0, array $tags = []): bool;

    public function has(string $key): bool;

    /**
     * @param array<int,string> $tags tags for grouped invalidation via deleteByTag()
     * @return mixed
     */
    public function callback(string $key, callable $callback, int $ttl = 0, array $tags = []);

    public function delete(string $key): bool;

    public function clear(): bool;

    /**
     * Legacy: attach a tag to an already stored key. Prefer the $tags
     * parameter of set()/callback() — this is a no-op for keys that have not
     * been written yet.
     */
    public function tagKey(string $tag, string $key): void;

    public function deleteByTag(string $tag): void;

    /**
     * Alias of delete(); implementations also remove the item from the stale cache.
     */
    public function deleteImmediately(string $key): bool;
}
