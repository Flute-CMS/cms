<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use Flute\Core\Cache\Contracts\CacheInterface;

/**
 * Shared cache-backed circuit breaker.
 *
 * State lives in the shared cache, so every worker sees the same breaker.
 * Logical key is "breaker:{service}"; ":" is reserved by the Symfony
 * cache backends, so the storage key uses "." instead.
 *
 * States:
 * - closed: calls allowed; consecutive failures are counted.
 * - open: failure_threshold reached; calls denied until cooldown_seconds pass.
 * - half-open: cooldown elapsed; exactly ONE probe is admitted per cooldown
 *   window — its success() closes the breaker, its failure() re-opens it.
 */
final class CircuitBreaker
{
    public const STATE_CLOSED = 'closed';

    public const STATE_OPEN = 'open';

    public const STATE_HALF_OPEN = 'half-open';

    public const DEFAULT_FAILURE_THRESHOLD = 5;

    public const DEFAULT_COOLDOWN_SECONDS = 60;

    private CacheInterface $cache;

    private array $config;

    /** @var callable(): int */
    private $clock;

    /**
     * @param array $config Shape: ['failure_threshold' => int, 'cooldown_seconds' => int,
     *                      'services' => [service => ['failure_threshold' => int, 'cooldown_seconds' => int]]]
     * @param callable(): int|null $clock Injectable time source (tests).
     */
    public function __construct(CacheInterface $cache, array $config = [], ?callable $clock = null)
    {
        $this->cache = $cache;
        $this->config = $config;
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * Whether a call to the service may proceed right now.
     *
     * In half-open state this admits exactly one probe and pushes the window
     * forward, so concurrent callers stay denied until the probe reports back.
     */
    public function allow(string $service): bool
    {
        $state = $this->read($service);

        if ($state === null || $state['failures'] < $this->failureThreshold($service)) {
            return true;
        }

        if (( $this->now() - $state['opened_at'] ) < $this->cooldownSeconds($service)) {
            return false;
        }

        $state['opened_at'] = $this->now();
        $state['probing'] = true;
        $this->write($service, $state);

        return true;
    }

    public function success(string $service): void
    {
        if ($this->read($service) !== null) {
            $this->cache->delete($this->storageKey($service));
        }
    }

    public function failure(string $service): void
    {
        $state = $this->read($service) ?? ['failures' => 0, 'opened_at' => 0, 'probing' => false];
        $state['failures']++;
        $state['probing'] = false;

        if ($state['failures'] >= $this->failureThreshold($service)) {
            $state['opened_at'] = $this->now();
        }

        $this->write($service, $state);
    }

    /**
     * Current breaker state for observability: closed | open | half-open.
     */
    public function state(string $service): string
    {
        $state = $this->read($service);

        if ($state === null || $state['failures'] < $this->failureThreshold($service)) {
            return self::STATE_CLOSED;
        }

        if (!empty($state['probing']) || ( $this->now() - $state['opened_at'] ) >= $this->cooldownSeconds($service)) {
            return self::STATE_HALF_OPEN;
        }

        return self::STATE_OPEN;
    }

    private function read(string $service): ?array
    {
        $state = $this->cache->get($this->storageKey($service));

        return is_array($state) && isset($state['failures'], $state['opened_at']) ? $state : null;
    }

    private function write(string $service, array $state): void
    {
        // Survive the cooldown plus a comparable failure-count window.
        $ttl = max($this->cooldownSeconds($service), 60) * 2;

        $this->cache->set($this->storageKey($service), $state, $ttl);
    }

    private function storageKey(string $service): string
    {
        return 'breaker.' . str_replace([':', '{', '}', '(', ')', '/', '\\', '@'], '.', $service);
    }

    private function failureThreshold(string $service): int
    {
        return (int) (
            $this->config['services'][$service]['failure_threshold'] ?? $this->config['failure_threshold']
            ?? self::DEFAULT_FAILURE_THRESHOLD
        );
    }

    private function cooldownSeconds(string $service): int
    {
        return (int) (
            $this->config['services'][$service]['cooldown_seconds'] ?? $this->config['cooldown_seconds']
            ?? self::DEFAULT_COOLDOWN_SECONDS
        );
    }

    private function now(): int
    {
        return ( $this->clock )();
    }
}
