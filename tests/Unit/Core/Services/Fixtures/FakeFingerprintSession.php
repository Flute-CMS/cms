<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services\Fixtures;

/** @internal In-memory session double for PasswordFingerprintSessionCheckTest. */
final class FakeFingerprintSession
{
    /** @var array<string, mixed> */
    public static array $store = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return self::$store[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        self::$store[$key] = $value;
    }
}
