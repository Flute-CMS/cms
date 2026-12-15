<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use Flute\Core\Cache\Adapters\RedisAdapterCacheDriver;
use Flute\Core\Services\FileLockService;
use Predis\ClientInterface;
use Predis\Response\Status;
use Redis;
use Throwable;

/**
 * Named locks with a lifetime: "only one of us does this, on any host".
 *
 * On a Redis cache the lock is one atomic `SET NX EX`, shared by every host. On
 * any other cache it is a file under flock — one host only, like the cache
 * itself. Not for money: a balance is guarded by its row lock.
 */
final class Locks
{
    private const RELEASE = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) end return 0";

    /** false = files, null = not resolved yet */
    private static Redis|ClientInterface|false|null $redis = null;

    /**
     * Take the lock for at most `$ttl` seconds, or learn at once that someone holds
     * it. Never waits and never throws: storage that cannot answer means "not acquired".
     */
    public static function acquire(string $name, int $ttl): ?LockHandle
    {
        return self::claim($name, $ttl) ?: null;
    }

    /**
     * Like acquire(), for a caller that treats the two refusals differently:
     * false = someone holds it, null = the store could not answer.
     */
    public static function claim(string $name, int $ttl): LockHandle|false|null
    {
        $ttl = max(1, $ttl);
        $token = bin2hex(random_bytes(16));
        $redis = self::redis();

        try {
            if ($redis !== false) {
                $key = self::redisKey($name);

                return self::redisAdd($redis, $key, $token, $ttl)
                    ? new LockHandle($name, static fn() => self::redisRelease($redis, $key, $token))
                    : false;
            }

            $file = self::file($name);
            $added = self::fileAdd($file, $token, $ttl);

            return $added === true ? new LockHandle($name, static fn() => self::fileRelease($file, $token)) : $added;
        } catch (Throwable $e) {
            self::warn('acquire', $e);

            return null;
        }
    }

    /**
     * "Seen for the first time": true for exactly one caller per `$ttl` seconds, on any
     * host. Null where no store can say so atomically (the cache is not Redis, or it
     * failed) — the caller falls back to what it did before.
     */
    public static function once(string $name, int $ttl): ?bool
    {
        $redis = self::redis();
        if ($redis === false) {
            return null;
        }

        try {
            return self::redisAdd($redis, self::redisKey($name), '1', max(1, $ttl));
        } catch (Throwable $e) {
            self::warn('once', $e);

            return null;
        }
    }

    /**
     * @internal tests: a client to use, false for files, null to resolve from the cache again
     */
    public static function via(Redis|ClientInterface|false|null $redis): void
    {
        self::$redis = $redis;
    }

    private static function redis(): Redis|ClientInterface|false
    {
        if (self::$redis === null) {
            try {
                $cache = cache();
                $client = $cache instanceof RedisAdapterCacheDriver ? $cache->client() : null;
                // A cluster or Relay connection speaks another dialect: files, as without Redis.
                self::$redis = $client instanceof Redis || $client instanceof ClientInterface ? $client : false;
            } catch (Throwable) {
                self::$redis = false;
            }
        }

        return self::$redis;
    }

    private static function redisKey(string $name): string
    {
        // Several sites (or parallel test workers with one key) may share one Redis; the key and the cache namespace keep their locks apart.
        $site = (string) config('app.key', '') . '|' . (string) config('cache.namespace', '');

        return 'flute:lock:' . substr(hash('sha256', $site), 0, 12) . ':' . sha1($name);
    }

    private static function redisAdd(Redis|ClientInterface $redis, string $key, string $token, int $ttl): bool
    {
        // phpredis and Predis take the options differently.
        $answer = $redis instanceof ClientInterface
            ? $redis->set($key, $token, 'EX', $ttl, 'NX')
            : $redis->set($key, $token, ['nx', 'ex' => $ttl]);

        return $answer === true || $answer instanceof Status && $answer->getPayload() === 'OK';
    }

    private static function redisRelease(Redis|ClientInterface $redis, string $key, string $token): void
    {
        try {
            $redis instanceof ClientInterface
                ? $redis->eval(self::RELEASE, 1, $key, $token)
                : $redis->eval(self::RELEASE, [$key, $token], 1);
        } catch (Throwable $e) {
            self::warn('release', $e);
        }
    }

    private static function file(string $name): string
    {
        $dir = FileLockService::directory() . '/ttl';

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true); // @: a concurrent request may create it first
        }

        return $dir . '/' . sha1($name) . '.lock';
    }

    /**
     * The file holds `<expires> <token>`; flock makes read-then-write one step.
     * False = held by someone else, null = the file could not be opened or locked.
     */
    private static function fileAdd(string $file, string $token, int $ttl): ?bool
    {
        // The sweep may remove an expired file between our open and our lock: retry on the new one.
        for ($try = 0; $try < 3; $try++) {
            $handle = fopen($file, 'c+');

            if ($handle === false) {
                return null;
            }
            if (!flock($handle, LOCK_EX)) {
                fclose($handle);

                return null;
            }

            try {
                clearstatcache(true, $file);

                $open = fstat($handle);
                $onDisk = @stat($file);

                if ($open === false || $onDisk === false || $open['ino'] !== $onDisk['ino']) {
                    continue;
                }

                if ((int) stream_get_contents($handle) > time()) {
                    return false;
                }

                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, ( time() + $ttl ) . ' ' . $token);
                fflush($handle);
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }

            // ponytail: expired files go in an occasional pass; make it a cron task if the directory ever grows.
            if (random_int(1, 200) === 1) {
                self::sweep(dirname($file));
            }

            return true;
        }

        return null;
    }

    private static function fileRelease(string $file, string $token): void
    {
        $handle = @fopen($file, 'r+');

        if ($handle === false) {
            return;
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);

            return;
        }

        if (str_ends_with((string) stream_get_contents($handle), ' ' . $token)) {
            ftruncate($handle, 0);
        }

        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @internal */
    public static function sweep(string $dir): void
    {
        foreach (glob($dir . '/*.lock') ?: [] as $file) {
            $handle = @fopen($file, 'r+');

            if ($handle === false) {
                continue;
            }

            if (flock($handle, LOCK_EX | LOCK_NB)) {
                if ((int) stream_get_contents($handle) <= time()) {
                    @unlink($file);
                }

                flock($handle, LOCK_UN);
            }

            fclose($handle);
        }
    }

    private static function warn(string $what, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning("locks.{$what}_failed: " . $e->getMessage());
        }
    }
}
