<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Cache\BackendDown;
use Memcached;
use RuntimeException;
use SessionHandlerInterface;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\MemcachedSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\RedisSessionHandler;
use Throwable;

/**
 * Picks the session storage with zero setup. `app.session.driver`:
 * - 'auto' (default): the cache's Redis/Memcached when `cache.client` is set and
 *   the server answers, otherwise lock-free files;
 * - 'redis' / 'memcached': that server, files when it does not answer;
 * - anything else: files.
 * Never PHP's native files handler — it locks the session for the whole request.
 */
final class SessionHandlerResolver
{
    /**
     * @param null|callable(string, string): SessionHandlerInterface $connect
     *        test seam: (backend, client) → handler; throws when unreachable
     * @return array{0: string, 1: SessionHandlerInterface} [driver in use, handler]
     */
    public static function resolve(
        string $wanted,
        string $cacheDriver,
        mixed $client,
        string $prefix,
        string $savePath,
        ?callable $connect = null,
    ): array {
        $backend = $wanted === 'auto' ? $cacheDriver : $wanted;

        // The real connection only: the cache already found the server down moments ago, or this did.
        $remembers = $connect === null;

        if (
            in_array($backend, ['redis', 'memcached'], true)
            && is_string($client)
            && $client !== ''
            && !( $remembers && BackendDown::recently($backend, $savePath) )
        ) {
            try {
                $connect ??= static fn(string $backend, string $client): SessionHandlerInterface => (
                    $backend === 'redis' ? new RedisSessionHandler(self::redis($client), [
                            'prefix' => $prefix,
                        ]) : new MemcachedSessionHandler(self::memcached($client), ['prefix' => $prefix])
                );

                return [$backend, $connect($backend, $client)];
            } catch (Throwable $e) {
                logs('session')->warning("{$backend} session storage unavailable, using files: " . $e->getMessage());

                if ($remembers) {
                    BackendDown::mark($backend, $savePath);
                }
            }
        }

        return ['file', new LockFreeFileSessionHandler($savePath)];
    }

    private static function redis(string $client): \Predis\ClientInterface|\Redis|\RedisArray|\RedisCluster|\Relay\Relay
    {
        $redis = RedisAdapter::createConnection($client, ['timeout' => 2]);

        if ($redis instanceof \Relay\Cluster) {
            throw new RuntimeException('a Relay cluster cannot hold sessions');
        }

        return $redis;
    }

    private static function memcached(string $client): Memcached
    {
        $memcached = MemcachedAdapter::createConnection($client);
        $versions = $memcached->getVersion();

        // Memcached connects lazily and reports a dead server as version 255.255.255.
        if (!is_array($versions) || $versions === [] || in_array('255.255.255', $versions, true)) {
            throw new RuntimeException('memcached server does not answer');
        }

        return $memcached;
    }
}
