<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

/** Decrypted gateway settings. Lives only inside a GatewayContext; never logged. */
final class GatewaySettings
{
    /** @param array<string, mixed> $values */
    public function __construct(
        private readonly array $values,
    ) {
    }

    public function has(string $key): bool
    {
        $value = $this->values[$key] ?? null;

        return $value !== null && $value !== '';
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (!isset($this->values[$key])) {
            return $default;
        }

        return filter_var($this->values[$key], FILTER_VALIDATE_BOOLEAN);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    /** @return list<array<string, mixed>> rows of a {@see Field::rows()} setting */
    public function rows(string $key): array
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
