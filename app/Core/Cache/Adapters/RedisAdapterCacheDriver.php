<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Adapters;

use Flute\Core\Cache\AbstractCacheDriver;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;

class RedisAdapterCacheDriver extends AbstractCacheDriver
{
    private const UNBOUNDED_LIFETIME = 604_800;

    private object $client;

    public function __construct(array $config, LoggerInterface $logger)
    {
        parent::__construct($config, $logger);

        // Symfony's default connect timeout is 30s — with a dead-but-routable
        // host every request would stall that long before the file-cache
        // fallback kicks in. DSN query params still override this.
        $client = RedisAdapter::createConnection($config['client'], ['timeout' => 2]);

        if ($client instanceof \Predis\ClientInterface) {
            // Predis connects lazily on first command; phpredis already
            // connected above. Fail here so CacheManager can degrade to the
            // file driver instead of every request paying a reconnect attempt.
            $client->connect();
        }
        $this->client = $client;

        $namespace = $config['namespace'] ?? '';
        // A new cache epoch moves to a fresh namespace and nothing deletes the old one's keys: without a lifetime they stay for good.
        $defaultLifetime = (int) ( $config['defaultLifetime'] ?? 0 ) ?: self::UNBOUNDED_LIFETIME;

        $this->cache = new RedisAdapter($client, $namespace, $defaultLifetime);

        $staleNamespace = $namespace !== '' ? $namespace . '_stale' : '_stale';
        $this->staleCache = new RedisAdapter($client, $staleNamespace, $defaultLifetime);

        $staleTtl = (int) ( $config['stale_ttl'] ?? 0 );
        if ($staleTtl > 0) {
            $this->staleTtl = $staleTtl;
        }

        $this->enableTagAwareness();
    }

    /** The connection itself (phpredis or Predis), for what a cache item cannot do: an atomic add. */
    public function client(): object
    {
        return $this->client;
    }
}
