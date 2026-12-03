<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

/**
 * A driver's cache in its gateway's key space, for what the gateway publishes; losing an entry must not change an outcome.
 */
final class GatewayCache
{
    public function __construct(
        private readonly string $gatewayId,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return cache()->get($this->key($key), $default);
    }

    /** @param int $ttl seconds, at least one: nothing a gateway hands out is valid forever */
    public function set(string $key, mixed $value, int $ttl): void
    {
        cache()->set($this->key($key), $value, max(1, $ttl));
    }

    public function forget(string $key): void
    {
        cache()->deleteImmediately($this->key($key));
    }

    private function key(string $key): string
    {
        return 'payments.gateway.' . $this->gatewayId . '.' . $key;
    }
}
