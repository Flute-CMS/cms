<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Cache\SWRQueue;
use Illuminate\View\FileViewFinder;

/**
 * View finder that persists the resolved view-name => file map in the application cache, so requests skip repeated stat() searches.
 * A hit is validated with is_file(), so a moved template self-heals; misses are written back once per request; a negative
 * is trusted until the cache or the epoch changes, except in dev and CLI.
 */
class CachingViewFinder extends FileViewFinder
{
    /** Resolved name => absolute path map, loaded lazily from the cache. */
    private ?array $persistentMap = null;

    private bool $dirty = false;

    private ?string $persistentKey = null;

    /**
     * Cache TTL for the resolved view map (seconds). Validated per-hit with
     * is_file(), so a generous TTL is safe.
     */
    private int $persistentTtl = 86400;

    public function find($name)
    {
        if (isset($this->views[$name])) {
            return $this->views[$name];
        }

        $trimmed = trim($name);
        $map = $this->loadPersistentMap();

        if (array_key_exists($trimmed, $map)) {
            $cached = $map[$trimmed];

            // Cached negative: fallback probing hits this constantly; trusted until the cache clears, except in dev and CLI.
            if ($cached === false && !self::filesMayAppear()) {
                throw new \InvalidArgumentException("View [{$name}] not found.");
            }

            if (is_string($cached) && $cached !== '' && is_file($cached)) {
                return $this->views[$name] = $cached;
            }

            // stale positive entry — fall through and re-resolve
        }

        try {
            $path = parent::find($name);
        } catch (\InvalidArgumentException $e) {
            $this->persistentMap[$trimmed] = false;
            $this->markDirty();

            throw $e;
        }

        $this->persistentMap[$trimmed] = $path;
        $this->markDirty();

        return $path;
    }

    /** Saved after the response too: a resident worker would otherwise keep what it found to itself until it exits. */
    private function markDirty(): void
    {
        $this->dirty = true;
        SWRQueue::queue('view.finder.map', fn() => $this->persistMap());
    }

    private static function filesMayAppear(): bool
    {
        return PHP_SAPI === 'cli' || function_exists('is_development') && is_development();
    }

    /**
     * Prepends a directory to a namespace; the persisted map is keyed by the hints, so it is re-derived under the new key.
     *
     * @param string $namespace
     * @param array<mixed>|string $hints
     */
    public function prependNamespace($namespace, $hints)
    {
        parent::prependNamespace($namespace, $hints);

        $this->flush();
        $this->persistMap();
        $this->persistentMap = null;
        $this->persistentKey = null;
        $this->dirty = false;
    }

    public function flushPersistentCache(): void
    {
        $this->persistentMap = [];
        $this->dirty = false;
        if ($this->persistentKey !== null && function_exists('cache')) {
            try {
                cache()->delete($this->persistentKey);
            } catch (\Throwable $e) {
                unset($e);
            }
        }
    }

    private function loadPersistentMap(): array
    {
        if ($this->persistentMap !== null) {
            return $this->persistentMap;
        }

        $this->persistentKey = 'view.finder.map.' . md5($this->persistentSignature());

        $loaded = [];
        if (function_exists('cache')) {
            try {
                $loaded = (array) cache()->get($this->persistentKey, []);
            } catch (\Throwable) {
                $loaded = [];
            }
        }

        return $this->persistentMap = $loaded;
    }

    /**
     * Signature of everything that affects resolution so admin / front /
     * installer (and any theme path set) keep independent maps.
     */
    private function persistentSignature(): string
    {
        $hints = $this->hints;
        ksort($hints);

        return (
            implode('|', $this->paths)
            . '#'
            . serialize($hints)
            . '#'
            . implode(',', $this->extensions)
            . '#'
            . self::epoch()
        );
    }

    /** Touch it and every persisted view map is stale — without clearing the whole cache (live AI runs keep theirs). */
    public const EPOCH_FILE = 'app/views-epoch';

    public static function bump(): void
    {
        if (function_exists('storage_path')) {
            @touch(storage_path(self::EPOCH_FILE));
            clearstatcache(true, storage_path(self::EPOCH_FILE));
        }
    }

    public static function epoch(): int
    {
        return function_exists('storage_path') ? (int) @filemtime(storage_path(self::EPOCH_FILE)) : 0;
    }

    private function persistMap(): void
    {
        if (!$this->dirty || $this->persistentKey === null || $this->persistentMap === null) {
            return;
        }

        if (function_exists('cache')) {
            try {
                cache()->set($this->persistentKey, $this->persistentMap, $this->persistentTtl);
            } catch (\Throwable $e) {
                unset($e);
            }
        }

        $this->dirty = false;
    }

    public function __destruct()
    {
        $this->persistMap();
    }
}
