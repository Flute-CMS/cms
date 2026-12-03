<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

/**
 * Snapshot of one profiled request: identity fields plus plain per-collector data arrays.
 */
final class Profile
{
    /**
     * @param array<string,array<string,mixed>> $collectors data map, collector-name => data
     */
    public function __construct(
        private readonly string $token,
        private readonly string $method,
        private readonly string $url,
        private readonly int $statusCode,
        private readonly int $time,
        private readonly string $ip,
        private array $collectors = [],
    ) {
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** Unix timestamp the request completed. */
    public function getTime(): int
    {
        return $this->time;
    }

    public function getIp(): string
    {
        return $this->ip;
    }

    /** @return array<string,array<string,mixed>> */
    public function getCollectors(): array
    {
        return $this->collectors;
    }

    public function hasCollector(string $name): bool
    {
        return isset($this->collectors[$name]);
    }

    /** @return array<string,mixed> */
    public function getCollectorData(string $name): array
    {
        $data = $this->collectors[$name] ?? [];

        return is_array($data) ? $data : [];
    }

    /** @param array<string,mixed> $data */
    public function setCollectorData(string $name, array $data): void
    {
        $this->collectors[$name] = $data;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'token' => $this->token,
            'method' => $this->method,
            'url' => $this->url,
            'status' => $this->statusCode,
            'time' => $this->time,
            'ip' => $this->ip,
            'collectors' => $this->collectors,
        ];
    }

    /** @param array<string,mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            (string) ( $a['token'] ?? '' ),
            (string) ( $a['method'] ?? 'GET' ),
            (string) ( $a['url'] ?? '/' ),
            (int) ( $a['status'] ?? 0 ),
            (int) ( $a['time'] ?? 0 ),
            (string) ( $a['ip'] ?? '' ),
            is_array($a['collectors'] ?? null) ? $a['collectors'] : [],
        );
    }
}
