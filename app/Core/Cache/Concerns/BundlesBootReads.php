<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use Flute\Core\Cache\SWRQueue;
use Throwable;

/**
 * One read for everything the application boot asks the cache for.
 *
 * Boot reads about two dozen entries, each a file or a round trip; they are kept under one key and loaded with one read.
 *
 * A bundled value is a copy: it lives BUNDLE_SECONDS, and a write, delete, deleteByTag() or clear() drops it.
 * A write landing between a rebuild's read and its save is served stale for at most BUNDLE_SECONDS.
 * Not used in debug mode, in the console or in a worker.
 */
trait BundlesBootReads
{
    private const BUNDLE_KEY = 'flute.boot_bundle.v1';

    private const BUNDLE_SECONDS = 30;

    /** An incomplete bundle is rebuilt no sooner than this after it was built: a key only one page asks for must not rebuild it on every request. */
    private const BUNDLE_SETTLE_SECONDS = 5;

    /** About four keys per active module; a bundle with more keys is not used. */
    private const BUNDLE_MAX_KEYS = 512;

    /** Null until the first read decides whether this request bundles at all. */
    private ?bool $bootReading = null;

    /** @var array<string, true> keys asked for while providers boot */
    private array $bootReads = [];

    /** @var array{at: float, built: int, keys: array<string, true>}|null what the stored bundle held when this process last looked */
    private ?array $bundleSeen = null;

    /** Called by the application once its providers have booted. */
    public function endBoot(): void
    {
        if ($this->bootReading !== true) {
            $this->bootReading = false;

            return;
        }

        $this->bootReading = false;
        $wanted = [];

        foreach (array_keys($this->bootReads) as $key) {
            if ($this->memoryCacheHit($key)) {
                $wanted[$key] = true;
            }
        }

        $this->bootReads = [];
        $seen = $this->bundleSeen;
        $missing = array_diff_key($wanted, $seen['keys'] ?? []);

        if (
            $wanted === []
            || count($wanted) > self::BUNDLE_MAX_KEYS
            || $missing === []
            || $seen !== null && $seen['built'] > ( time() - self::BUNDLE_SETTLE_SECONDS )
        ) {
            return;
        }

        SWRQueue::queue('cache.boot_bundle', function () use ($wanted): void {
            $this->buildBundle(array_keys($wanted));
        });
    }

    private function noteBootRead(string $key): void
    {
        if ($this->bootReading === false) {
            return;
        }

        if ($this->bootReading === null) {
            $this->bootReading = $this->bundlesBoot();

            if (!$this->bootReading) {
                return;
            }

            $this->loadBundle();
        }

        $this->bootReads[$key] = true;
    }

    /** Whether this process is a web request in its boot, outside debug mode. */
    protected function bundlesBoot(): bool
    {
        try {
            return (
                !( defined('FLUTE_WORKER') && FLUTE_WORKER )
                && function_exists('is_debug')
                && !is_debug()
                && function_exists('app')
                && !app()->isBooted()
                && config('cache.boot_bundle', true) !== false
            );
        } catch (Throwable) {
            return false;
        }
    }

    /** Puts the stored bundle into the in-process memory. */
    private function loadBundle(): void
    {
        $bundle = $this->readBundle();

        if ($bundle === null) {
            return;
        }

        $left = max(1, self::BUNDLE_SECONDS - ( time() - $bundle['built'] ));

        foreach ($bundle['values'] as $key => $value) {
            if (!array_key_exists($key, $this->memoryCache)) {
                $this->memoryCacheStore((string) $key, $value, $left);
            }
        }
    }

    /** @return array{built: int, values: array<string, mixed>}|null */
    private function readBundle(): ?array
    {
        $this->bundleSeen = ['at' => microtime(true), 'built' => 0, 'keys' => []];

        try {
            $item = $this->cache->getItem(self::BUNDLE_KEY);
            $bundle = $item->isHit() ? $item->get() : null;
        } catch (Throwable) {
            return null;
        }

        if (
            !is_array($bundle)
            || !is_array($bundle['values'] ?? null)
            || (int) ( $bundle['built'] ?? 0 ) <= ( time() - self::BUNDLE_SECONDS )
        ) {
            return null;
        }

        $this->bundleSeen['built'] = (int) $bundle['built'];
        $this->bundleSeen['keys'] = array_fill_keys(array_keys($bundle['values']), true);

        return ['built' => (int) $bundle['built'], 'values' => $bundle['values']];
    }

    /**
     * Read from the store itself, never from this process's memory: a bundle must not carry a value further
     * than the entry it copies.
     *
     * @param list<string> $keys
     */
    private function buildBundle(array $keys): void
    {
        try {
            $values = [];

            foreach ($this->cache->getItems($keys) as $key => $item) {
                if ($item->isHit()) {
                    $values[(string) $key] = $item->get();
                }
            }

            if ($values === []) {
                return;
            }

            $item = $this->cache->getItem(self::BUNDLE_KEY);
            $item->set(['built' => time(), 'values' => $values]);
            $item->expiresAfter(self::BUNDLE_SECONDS);
            $this->cache->save($item);
        } catch (Throwable $e) {
            $this->logger->debug('Boot bundle not written: ' . $e->getMessage());
        }
    }

    /**
     * A key was written or deleted (null: something this process cannot name was): the bundle goes when it
     * holds that key. A process that has not looked at the bundle for a while looks again first.
     */
    private function dropBundle(?string $key): void
    {
        if ($key === self::BUNDLE_KEY) {
            return;
        }

        unset($this->bootReads[$key ?? '']);

        if ($key !== null) {
            if (
                $this->bundleSeen === null
                || $this->bundleSeen['at'] < ( microtime(true) - self::BUNDLE_SETTLE_SECONDS )
            ) {
                $this->readBundle();
            }

            if (!isset($this->bundleSeen['keys'][$key])) {
                return;
            }
        }

        try {
            $this->cache->deleteItem(self::BUNDLE_KEY);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — it expires by itself within BUNDLE_SECONDS.
        }

        $this->bundleSeen = ['at' => microtime(true), 'built' => 0, 'keys' => []];
    }
}
