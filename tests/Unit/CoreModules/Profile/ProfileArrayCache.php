<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

final class ProfileArrayCache
{
    private array $values = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $this->values[$key] = $value;

        return true;
    }
}
