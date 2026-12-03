<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations;

use Closure;
use DateTimeImmutable;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Integrations\Concerns\CountsOutcomes;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Core\Resilience\OutboundHttp;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * The one way out to an external HTTP API: a GET whose answer is cached per data
 * block, served stale when the service, its budget or the limit store fails, and
 * never fetched past the service's shared budget. A cache hit costs nothing; of
 * simultaneous misses of one record only the first goes out.
 */
final class ExternalApi
{
    use CountsOutcomes;

    private Closure $clock;

    private ExternalApiNetwork $network;

    /**
     * @param ?Closure(list<string>, int, int, bool): float $limiter spends (or, simulated, reads) a token bucket
     * @param ?Closure(): ?string $ip the visitor the per-IP limit applies to; null = nobody to limit
     * @param mixed $handler Guzzle handler for tests
     * @param float $flightWait seconds a miss waits for the process already fetching the same record
     */
    public function __construct(
        private readonly ExternalApiRegistry $registry,
        private readonly ?CacheInterface $cache = null,
        ?OutboundHttp $http = null,
        ?CircuitBreaker $breaker = null,
        ?Closure $limiter = null,
        ?Closure $ip = null,
        ?Closure $clock = null,
        ?LoggerInterface $logger = null,
        ?string $lockDir = null,
        mixed $handler = null,
        float $flightWait = 2.0,
    ) {
        $this->clock = $clock ?? static fn(): int => time();
        $this->network = new ExternalApiNetwork(
            $registry,
            $http,
            $breaker,
            $limiter,
            $ip,
            $this->clock,
            $logger,
            $lockDir,
            $handler,
            $flightWait,
        );
    }

    /**
     * @param string $path relative to the service's registered base address
     * @param array<string, scalar|list<scalar>> $query without the API key — the registry adds it
     * @param int $ttl how long the answer counts as fresh, seconds
     * @param list<string> $tags cache tags of the caller
     * @param ?int $negativeTtl how long "no such thing" is remembered; null = service default
     * @param ?int $staleTtl how long past $ttl the answer may still be served on failure; null = service default
     * @param ?list<int> $missingStatuses statuses that mean "no such thing" for this call; null = service default
     * @param array{headers?: array<string, string>, query?: array<string, string>} $as whose credential this call
     *        carries (a user's bearer) over the service's own; it is part of the record, so two users never share one
     */
    public function get(
        string $service,
        string $path,
        array $query,
        int $ttl,
        array $tags = [],
        ?int $negativeTtl = null,
        ?int $staleTtl = null,
        ?array $missingStatuses = null,
        array $as = [],
    ): ExternalResult {
        $def = $this->registry->definition($service);
        $key = $this->key($service, $path, $query, $as);
        $entry = $this->read($key);
        $hit = $this->fresh($entry, $ttl);

        if ($hit !== null) {
            $this->count($service, 'cached');

            return $hit;
        }

        $flight = $this->network->flight($key);

        try {
            if ($flight !== null) {
                $entry = $this->read($key);
                $hit = $this->fresh($entry, $ttl);

                if ($hit !== null) {
                    $this->count($service, 'cached');

                    return $hit;
                }
            }

            if ($flight === false) {
                return $this->fallback($service, $entry, 'busy');
            }

            $answer = $this->network->request(
                $service,
                $def,
                $path,
                $query,
                $missingStatuses ?? $def['missing_statuses'],
                $as,
            );

            if (is_array($answer) && $def['unavailable'] !== null) {
                $answer = $def['unavailable']($answer, $path) ?? $answer;
            }

            if (is_string($answer)) {
                return $this->fallback($service, $entry, $answer);
            }

            if ($answer !== null && $def['empty'] !== null && $def['empty']($answer)) {
                $answer = null;
            }

            return $answer === null
                ? $this->store($service, $key, null, $negativeTtl ?? $def['negative_ttl'], $tags)
                : $this->store($service, $key, $answer, $ttl + ( $staleTtl ?? $def['stale_ttl'] ), $tags);
        } finally {
            $this->network->land($flight);
        }
    }

    /**
     * Many ids of one list endpoint, each cached on its own: only the misses go out,
     * `$chunk` ids per request, and an id the answer does not mention is remembered as missing.
     * The record of one id is addressed as `[$param => $id] + $query` in cached()/expire()/forget().
     *
     * @param list<string> $ids
     * @param callable(array<array-key, mixed>): array<array-key, array<array-key, mixed>> $split answer → id => row
     * @param array<string, scalar> $query
     * @param list<string> $tags
     *
     * @return array<array-key, ExternalResult> keyed by id
     */
    public function batch(
        string $service,
        string $path,
        string $param,
        array $ids,
        int $ttl,
        callable $split,
        array $query = [],
        array $tags = [],
        ?int $negativeTtl = null,
        ?int $staleTtl = null,
        int $chunk = 100,
    ): array {
        $def = $this->registry->definition($service);
        $results = [];
        $misses = [];

        foreach (array_unique(array_map('strval', $ids)) as $id) {
            $key = $this->key($service, $path, [$param => $id] + $query);
            $entry = $this->read($key);
            $hit = $this->fresh($entry, $ttl);

            if ($hit === null) {
                $misses[$id] = [$key, $entry];

                continue;
            }

            $this->count($service, 'cached');
            $results[$id] = $hit;
        }

        foreach (array_chunk($misses, max(1, $chunk), true) as $part) {
            $flight = $this->network->flight(
                "extapi.{$service}.batch." . sha1($path . "\n" . implode(',', array_keys($part))),
            );

            try {
                foreach ($flight === null ? [] : $part as $id => [$key]) {
                    $entry = $this->read($key);
                    $hit = $this->fresh($entry, $ttl);
                    $part[$id] = [$key, $entry];

                    if ($hit !== null) {
                        $this->count($service, 'cached');
                        $results[$id] = $hit;
                        unset($part[$id]);
                    }
                }

                if ($part === []) {
                    continue;
                }

                $answer = $flight === false
                    ? 'busy'
                    : $this->network->request(
                        $service,
                        $def,
                        $path,
                        [$param => implode(',', array_keys($part))] + $query,
                        $def['missing_statuses'],
                    );
                $rows = is_array($answer) ? $split($answer) : [];

                foreach ($part as $id => [$key, $entry]) {
                    $row = $rows[$id] ?? null;
                    $results[$id] = match (true) {
                        is_string($answer) => $this->fallback($service, $entry, $answer),
                        is_array($row) => $this->store(
                            $service,
                            $key,
                            $row,
                            $ttl + ( $staleTtl ?? $def['stale_ttl'] ),
                            $tags,
                        ),
                        default => $this->store($service, $key, null, $negativeTtl ?? $def['negative_ttl'], $tags),
                    };
                }
            } finally {
                $this->network->land($flight);
            }
        }

        return $results;
    }

    /** What the cache holds for a request, without the network: fresh, stale, missing or null. */
    public function cached(string $service, string $path, array $query, int $ttl, array $as = []): ?ExternalResult
    {
        $entry = $this->read($this->key($service, $path, $query, $as));

        return $this->fresh($entry, $ttl) ?? $this->stale($entry);
    }

    /** Drop the record together with its stale copy. */
    public function forget(string $service, string $path, array $query, array $as = []): void
    {
        $this->cache()->deleteImmediately($this->key($service, $path, $query, $as));
    }

    /** Drop every record written with the tag (the caller's own, or `extapi.<service>` for a whole service). */
    public function forgetTag(string $tag): void
    {
        $this->cache()->deleteByTag($tag);
    }

    /** Make the next get() go to the network while keeping the record as the stale copy. */
    public function expire(string $service, string $path, array $query): void
    {
        $key = $this->key($service, $path, $query);
        $entry = $this->read($key);

        if ($entry === null) {
            return;
        }

        $left = $entry['until'] - $this->now();

        if ($entry['missing'] || $left <= 0) {
            $this->cache()->deleteImmediately($key);

            return;
        }

        $this->cache()->set($key, ['expired' => true] + $entry, $left, $entry['tags']);
    }

    /**
     * Use of the service's shared budget. The bucket refills continuously, so
     * `resets_at` is when it is full again.
     *
     * @return array{limit: int, used: int, resets_at: int}
     */
    public function budget(string $service): array
    {
        return $this->network->budget($service);
    }

    /** State of the service's breaker: closed | open | half-open. */
    public function breakerState(string $service): string
    {
        return $this->network->breakerState($service);
    }

    private function key(string $service, string $path, array $query, array $as = []): string
    {
        if (str_contains($path, '://') || str_starts_with($path, '//')) {
            throw new InvalidArgumentException('An external API path is relative to the registered base address.');
        }

        ksort($query);
        $whose = $as === [] ? '' : "\n" . hash('sha256', serialize($as));

        return "extapi.{$service}.v1." . sha1(ltrim($path, '/') . "\n" . http_build_query($query) . $whose);
    }

    /** @return ?array<string, mixed> {v, data, missing, fetched_at, until, expired, tags} */
    private function read(string $key): ?array
    {
        $entry = $this->cache()->get($key);

        return is_array($entry) && ( $entry['v'] ?? null ) === 1 ? $entry : null;
    }

    /**
     * @param array<array-key, mixed>|null $data null = "no such thing"
     * @param list<string> $tags
     */
    private function store(string $service, string $key, ?array $data, int $lifetime, array $tags): ExternalResult
    {
        $now = $this->now();
        $tags = ['extapi.' . $service, ...$tags];

        $this->cache()->set(
            $key,
            [
                'v' => 1,
                'data' => $data,
                'missing' => $data === null,
                'fetched_at' => $now,
                'until' => $now + $lifetime,
                'expired' => false,
                'tags' => $tags,
            ],
            $lifetime,
            $tags,
        );
        $this->count($service, $data === null ? 'missing' : 'fetched');

        return new ExternalResult(
            $data === null ? ExternalResult::MISSING : ExternalResult::FRESH,
            $data,
            self::at($now),
        );
    }

    private function fresh(?array $entry, int $ttl): ?ExternalResult
    {
        $now = $this->now();

        if ($entry === null || $entry['expired'] || $now >= $entry['until']) {
            return null;
        }

        if ($entry['missing']) {
            return new ExternalResult(ExternalResult::MISSING, null, self::at($entry['fetched_at']));
        }

        return ( $now - $entry['fetched_at'] ) < $ttl
            ? new ExternalResult(ExternalResult::FRESH, $entry['data'], self::at($entry['fetched_at']))
            : null;
    }

    private function stale(?array $entry): ?ExternalResult
    {
        return $entry === null || $entry['missing'] || $this->now() >= $entry['until']
            ? null
            : new ExternalResult(ExternalResult::STALE, $entry['data'], self::at($entry['fetched_at']));
    }

    private function fallback(string $service, ?array $entry, string $reason): ExternalResult
    {
        $stale = $this->stale($entry);
        $this->count($service, $stale === null ? 'unavailable' : 'stale');

        return $stale ?? new ExternalResult(ExternalResult::UNAVAILABLE, null, null, $reason);
    }

    private function cache(): CacheInterface
    {
        return $this->cache ?? cache();
    }

    private function now(): int
    {
        return ( $this->clock )();
    }

    private static function at(int $timestamp): DateTimeImmutable
    {
        return ( new DateTimeImmutable() )->setTimestamp($timestamp);
    }
}
