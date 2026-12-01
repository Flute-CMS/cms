<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations;

use Closure;
use InvalidArgumentException;

/**
 * Which external services the transport may call. A module adds its own in `boot()`;
 * the `resilience.http.services.<service>` settings row overrides the registered
 * defaults, so an administrator can always tighten a budget.
 */
final class ExternalApiRegistry
{
    private const DEFAULTS = [
        'rate' => null,
        'per_ip' => null,
        'concurrency' => 0,
        'negative_ttl' => 300,
        'stale_ttl' => 604800,
        'missing_statuses' => [404],
        'proxy' => null,
        'empty' => null,
        'unavailable' => null,
        'judge' => null,
        'scalar' => false,
        'max_bytes' => null,
    ];

    /** @var array<string, array<string, mixed>> */
    private array $services = [];

    /** @param array<string, mixed> $config the `resilience.http.services` map */
    public function __construct(
        private readonly array $config = [],
    ) {
    }

    /**
     * @param ?callable $auth fn(): ?array{headers?: array<string,string>, query?: array<string,string>} — called on
     *                        every network request; null = the service has no key yet, nothing is sent
     * @param array{rate?: array{limit:int, per:int}, per_ip?: array{limit:int, per:int}, concurrency?: int,
     *              negative_ttl?: int, stale_ttl?: int, missing_statuses?: list<int>,
     *              proxy?: string|list<string>|callable|null, empty?: callable, unavailable?: callable,
     *              judge?: callable, scalar?: bool, max_bytes?: int} $defaults
     *        `empty`: fn(array $data): bool — a 200 answer that means "no such thing" (kept as missing)
     *        `unavailable`: fn(array $data, string $path): ?string — a 200 answer that tells nothing; the string is
     *        the failure reason (the stale copy is served, nothing is cached), null = a real answer
     *        `judge`: fn(array $auth, int $status, string $path): ?string — sees every answer with the credential it
     *        was sent with, before the status is read; a string fails the request with that reason (nothing cached)
     *        `scalar`: the service answers with a bare value (`1`, `"ok"`, plain text) — it arrives as
     *        `['value' => …]`, decoded when it is JSON, trimmed text otherwise
     *        `max_bytes`: a longer answer is refused as `too_large`; a scalar service is capped at 64 KiB
     *        by default, any other is not capped
     */
    public function register(string $service, string $baseUri, ?callable $auth = null, array $defaults = []): void
    {
        if (preg_match('/^[a-z0-9_]+$/', $service) !== 1) {
            throw new InvalidArgumentException("External service key [{$service}] must match [a-z0-9_]+.");
        }

        if (!str_starts_with($baseUri, 'https://')) {
            throw new InvalidArgumentException("External service [{$service}] must have an https base address.");
        }

        $this->services[$service] =
            [
                'base_uri' => rtrim($baseUri, '/') . '/',
                'auth' => $auth === null ? null : Closure::fromCallable($auth),
            ] + $defaults;
    }

    public function has(string $service): bool
    {
        return isset($this->services[$service]);
    }

    /** @return list<string> */
    public function services(): array
    {
        return array_keys($this->services);
    }

    /** @return array<string, mixed> */
    public function definition(string $service): array
    {
        if (!isset($this->services[$service])) {
            throw new InvalidArgumentException("External service [{$service}] is not registered.");
        }

        $configured = array_filter(
            array_intersect_key((array) ( $this->config[$service] ?? [] ), self::DEFAULTS),
            static fn(mixed $value): bool => $value !== null,
        );

        return $configured + $this->services[$service] + self::DEFAULTS;
    }
}
