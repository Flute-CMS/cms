<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Closure;
use Flute\Core\Cache\Contracts\CacheInterface;

/** Keeps everything forever: the transport judges age by its own clock. */
final class ExternalApiSpyCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $items = [];

    /** @var array<string, list<string>> */
    public array $tags = [];

    /** @var ?Closure(string $operation, string $key): void runs before every get and set; may throw or write */
    public ?Closure $tap = null;

    public function get(string $key, $default = null)
    {
        $this->tap?->__invoke('get', $key);

        return $this->items[$key] ?? $default;
    }

    public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
    {
        $this->tap?->__invoke('set', $key);

        $this->items[$key] = $value;
        $this->tags[$key] = $tags;

        return true;
    }

    public function has(string $key): bool
    {
        return isset($this->items[$key]);
    }

    public function callback(string $key, callable $callback, int $ttl = 0, array $tags = [])
    {
        return $this->items[$key] ??= $callback();
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key], $this->tags[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->items = $this->tags = [];

        return true;
    }

    public function tagKey(string $tag, string $key): void
    {
    }

    public function deleteByTag(string $tag): void
    {
        foreach ($this->tags as $key => $tags) {
            if (in_array($tag, $tags, true)) {
                $this->delete($key);
            }
        }
    }

    public function deleteImmediately(string $key): bool
    {
        return $this->delete($key);
    }
}
