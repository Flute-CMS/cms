<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Flute\Core\Cache\Concerns\BundlesBootReads;
use Flute\Core\Cache\Concerns\HandlesCacheTags;
use Flute\Core\Cache\Concerns\ManagesMemoryCache;
use Flute\Core\Cache\Concerns\ManagesStaleCache;
use Flute\Core\Cache\Concerns\PrunesCacheStorage;
use Flute\Core\Cache\Concerns\ResolvesAdapterKeys;
use Flute\Core\Cache\Concerns\RunsCacheCallbacks;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Debug\RuntimeMetrics;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Throwable;

/**
 * Base cache driver: tag awareness, an in-process memory layer, and stale-while-revalidate when `$staleCache` is set.
 */
abstract class AbstractCacheDriver implements CacheInterface
{
    use BundlesBootReads;
    use HandlesCacheTags;
    use ManagesMemoryCache;
    use ManagesStaleCache;
    use PrunesCacheStorage;
    use ResolvesAdapterKeys;
    use RunsCacheCallbacks;

    /** How long a callback() miss waits for another process computing the same key. */
    protected const STAMPEDE_WAIT_SECONDS = 2.0;

    protected array $config;

    protected AdapterInterface $cache;

    /**
     * Optional secondary cache adapter for stale data (SWR).
     * Concrete drivers set this in their constructors.
     */
    protected ?AdapterInterface $staleCache = null;

    /**
     * The raw (pre-TagAwareAdapter) adapters. Key enumeration
     * ({@see Concerns\ResolvesAdapterKeys}) needs the concrete adapter type.
     */
    protected ?AdapterInterface $innerCache = null;

    protected ?AdapterInterface $innerStaleCache = null;

    /**
     * TTL for stale cache entries (default 24 hours).
     */
    protected int $staleTtl = 86400;

    protected LoggerInterface $logger;

    public function __construct(array $config, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
        self::loadEntityProxiesOnDemand();
    }

    /**
     * Declares the ORM's entity proxy classes on demand, so a cache read before any entity query still restores the value.
     */
    private static function loadEntityProxiesOnDemand(): void
    {
        static $registered = false;

        if ($registered) {
            return;
        }

        $registered = true;
        $suffix = "\u{a0}Cycle\u{a0}ORM\u{a0}Proxy";

        spl_autoload_register(static function (string $class) use ($suffix): void {
            if (!str_ends_with($class, $suffix)) {
                return;
            }

            $entity = substr($class, 0, -strlen($suffix));
            $cut = strrpos($class, '\\');

            if (!class_exists($entity) || ( new \ReflectionClass($entity) )->isFinal()) {
                return;
            }

            // Only the name of a class that exists reaches the code below.
            // @mago-expect lint:no-eval
            eval(( $cut === false ? '' : 'namespace ' . substr($class, 0, $cut) . ';' )
                . '#[\\AllowDynamicProperties] class '
                . ( $cut === false ? $class : substr($class, $cut + 1) )
                . ' extends \\'
                . $entity
                . ' implements \\Cycle\\ORM\\EntityProxyInterface { use \\Cycle\\ORM\\Mapper\\Proxy\\EntityProxyTrait; }');
        });
    }

    public function getAdapter(): AdapterInterface
    {
        return $this->cache;
    }

    /**
     * Wraps the adapters in TagAwareAdapter; concrete drivers call this at the end of their constructors.
     */
    protected function enableTagAwareness(): void
    {
        if (!$this->cache instanceof TagAwareAdapterInterface) {
            $this->innerCache = $this->cache;
            $this->cache = new TagAwareAdapter($this->cache);
        }

        if ($this->staleCache !== null && !$this->staleCache instanceof TagAwareAdapterInterface) {
            $this->innerStaleCache = $this->staleCache;
            $this->staleCache = new TagAwareAdapter($this->staleCache);
        }
    }

    /**
     * @param mixed $default
     * @throws InvalidArgumentException
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed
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

        RuntimeMetrics::cacheMiss();

        return $default;
    }

    /**
     * Several keys in one read of the store (one round trip for Redis or Memcached): what a list asks for each
     * of its rows. Only the hits come back.
     *
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function many(array $keys): array
    {
        $found = [];
        $asked = [];
        foreach (array_unique($keys) as $key) {
            if ($this->memoryCacheHit($key, $value)) {
                RuntimeMetrics::cacheHit();
                $found[$key] = $value;
            } else {
                $asked[] = $key;
            }
        }
        if ($asked === []) {
            return $found;
        }
        try {
            foreach ($this->cache->getItems($asked) as $key => $item) {
                if ($item->isHit()) {
                    RuntimeMetrics::cacheHit();
                    $found[(string) $key] = $item->get();
                    $this->memoryCacheStore((string) $key, $found[(string) $key]);
                } else {
                    RuntimeMetrics::cacheMiss();
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — an unreadable store: everything asked is a miss.
        }

        return $found;
    }

    /**
     * @param mixed $value
     * @param array<int,string> $tags tags for grouped invalidation via deleteByTag()
     * @throws InvalidArgumentException
     */
    public function set(string $key, mixed $value, int $ttl = 0, array $tags = []): bool
    {
        RuntimeMetrics::cacheWrite();
        $this->dropBundle($key);
        $this->memoryCacheStore($key, $value, $ttl);

        $item = $this->cache->getItem($key);

        $item->set($value);
        if ($ttl > 0) {
            $item->expiresAfter($ttl);
        }
        $this->tagItem($item, $tags, $key);

        $result = $this->cache->save($item);

        if (!$result) {
            static $reportedFailures = [];

            $adapter = $this->cache::class;
            if (isset($reportedFailures[$adapter])) {
                $this->saveToStale($key, $value, $ttl, $tags);

                return $result;
            }

            $reportedFailures[$adapter] = true;
            $type = is_object($value) ? $value::class : gettype($value);
            $sizeHint = null;

            try {
                $sizeHint = is_string($value) ? strlen($value) : ( is_array($value) ? count($value) : null );
            } catch (Throwable) {
                $sizeHint = null;
            }
            $this->logger->warning('Failed to save cache item; serving request without persistent cache', [
                'adapter' => $adapter,
                'key_hash' => hash('sha256', $key),
                'ttl' => $ttl,
                'value_type' => $type,
                'value_size_hint' => $sizeHint,
            ]);
        }

        $this->saveToStale($key, $value, $ttl, $tags);

        return $result;
    }

    /**
     * Delete value from both main and stale cache.
     *
     * @throws InvalidArgumentException
     */
    public function delete(string $key): bool
    {
        unset($this->memoryCache[$key]);
        unset($this->memoryCacheExpiresAt[$key]);
        $this->dropBundle($key);

        $result = $this->cache->deleteItem($key);

        if ($this->staleCache) {
            try {
                $result = $this->staleCache->deleteItem($key) && $result;
            } catch (Throwable $e) {
                $this->logger->debug('Failed to delete stale cache item', [
                    'key_hash' => hash('sha256', $key),
                    'exception' => $e,
                ]);
            }
        }

        return $result;
    }

    /**
     * Alias of delete(), which already removes the key from main and stale caches.
     *
     * @throws InvalidArgumentException
     */
    public function deleteImmediately(string $key): bool
    {
        return $this->delete($key);
    }

    /**
     * Drops the in-process L1 state only. A resident worker calls this between
     * requests: without it a value another process deleted or re-tagged stays
     * served from this process's memory for the worker's whole lifetime.
     */
    public function flushMemory(): void
    {
        $this->memoryCache = [];
        $this->memoryCacheExpiresAt = [];
        $this->tagMemory = [];
    }

    public function clear(): bool
    {
        $this->memoryCache = [];
        $this->memoryCacheExpiresAt = [];
        $this->tagMemory = [];

        SWRQueue::flush();

        if ($this->staleCache) {
            try {
                $this->staleCache->clear();
            } catch (Throwable $e) {
                $this->logger->debug('Failed to clear stale cache', [
                    'exception' => $e,
                ]);
            }
        }

        return $this->cache->clear();
    }

    public function commit(): bool
    {
        return $this->cache->commit();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function has(string $key): bool
    {
        if ($this->memoryCacheHit($key)) {
            return true;
        }

        $item = $this->cache->getItem($key);

        return $item->isHit();
    }
}
