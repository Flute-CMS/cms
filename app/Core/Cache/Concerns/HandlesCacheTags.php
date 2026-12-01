<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;

/**
 * Tag registration and tag-based invalidation for both the main and the
 * stale pool of {@see \Flute\Core\Cache\AbstractCacheDriver}.
 */
trait HandlesCacheTags
{
    protected array $tagMemory = [];

    /**
     * Legacy shim: attach a tag to an already stored key; a no-op before the key is written, so call it after the write.
     */
    public function tagKey(string $tag, string $key): void
    {
        $memKey = $tag . '|' . $key;
        if (isset($this->tagMemory[$memKey])) {
            return;
        }
        $this->tagMemory[$memKey] = true;

        foreach ([$this->cache, $this->staleCache] as $pool) {
            if (!$pool instanceof TagAwareAdapterInterface) {
                continue;
            }

            try {
                $item = $pool->getItem($key);
                if (!$item->isHit()) {
                    continue;
                }

                $metadata = $item->getMetadata();

                $existingTags = (array) ( $metadata[ItemInterface::METADATA_TAGS] ?? [] );
                if (isset($existingTags[$tag]) || in_array($tag, $existingTags, true)) {
                    continue;
                }

                // Preserve the original expiry — a bare re-save would reset it.
                $expiry = $metadata[ItemInterface::METADATA_EXPIRY] ?? null;
                if (is_int($expiry) || is_float($expiry)) {
                    $item->expiresAt(\DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $expiry)) ?: null);
                }

                $item->tag($tag);
                $pool->save($item);
            } catch (Throwable $e) {
                $this->logger->warning("Failed to register cache key '{$key}' under tag '{$tag}': " . $e->getMessage());
            }
        }
    }

    /**
     * Invalidate every cache entry tagged with the given tag (main + stale).
     */
    public function deleteByTag(string $tag): void
    {
        // The L1 memory cache is keyed by cache key, not tag — flush it whole
        // so no stale tagged value survives inside this process.
        $this->memoryCache = [];
        $this->memoryCacheExpiresAt = [];
        $this->dropBundle(null);

        foreach (array_keys($this->tagMemory) as $memKey) {
            if (str_starts_with($memKey, $tag . '|')) {
                unset($this->tagMemory[$memKey]);
            }
        }

        foreach ([$this->cache, $this->staleCache] as $pool) {
            if (!$pool instanceof TagAwareAdapterInterface) {
                continue;
            }

            try {
                $pool->invalidateTags([$tag]);
            } catch (Throwable $e) {
                $this->logger->warning("Failed to delete cache by tag '{$tag}': " . $e->getMessage());
            }
        }
    }

    /**
     * @param array<int,string> $tags
     */
    private function tagItem(object $item, array $tags, string $key): void
    {
        if ($tags === [] || !method_exists($item, 'tag')) {
            return;
        }

        try {
            $item->tag($tags);

            foreach ($tags as $tag) {
                $this->tagMemory[$tag . '|' . $key] = true;
            }
        } catch (Throwable $e) {
            $this->logger->warning('Failed to tag cache item', [
                'key_hash' => hash('sha256', $key),
                'exception' => $e,
            ]);
        }
    }
}
