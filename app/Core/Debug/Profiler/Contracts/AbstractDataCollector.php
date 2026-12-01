<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Contracts;

/**
 * Base for profiler collectors: holds the collected data and typed accessors.
 */
abstract class AbstractDataCollector implements DataCollectorInterface
{
    /** @var array<string,mixed> */
    protected array $data = [];

    /** @return array<string,mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Restore collected data from a stored Profile, so a past request renders like a live one.
     *
     * @param array<string,mixed> $data
     */
    public function hydrate(array $data): void
    {
        $this->data = $data;
    }

    /**
     * Panel partial named after getName(); override only if the panel name differs.
     */
    public function getTemplate(): string
    {
        return 'profiler::panels.' . $this->getName();
    }

    public function getToolbarSegment(): ?string
    {
        return null;
    }

    /**
     * One of normal | warning | error; tints the /_profiler sidebar entry.
     */
    public function getStatus(): string
    {
        return 'normal';
    }

    /** @param array<string,mixed> $data */
    protected function setData(array $data): void
    {
        $this->data = $data;
    }

    protected function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    protected function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    protected function getInt(string $key, int $default = 0): int
    {
        return (int) ( $this->data[$key] ?? $default );
    }

    protected function getFloat(string $key, float $default = 0.0): float
    {
        return (float) ( $this->data[$key] ?? $default );
    }

    /**
     * @param array<string,mixed> $default
     * @return array<string,mixed>
     */
    protected function getArray(string $key, array $default = []): array
    {
        $v = $this->data[$key] ?? $default;

        return is_array($v) ? $v : $default;
    }
}
