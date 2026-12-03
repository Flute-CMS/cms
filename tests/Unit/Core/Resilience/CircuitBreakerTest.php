<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Resilience;

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

final class CircuitBreakerTest extends FluteTestCase
{
    private int $now = 1_000_000;

    public function test_closed_breaker_allows_and_failures_below_threshold_keep_it_closed(): void
    {
        $breaker = $this->breaker();

        self::assertTrue($breaker->allow('steam'));
        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('steam'));

        for ($i = 0; $i < ( CircuitBreaker::DEFAULT_FAILURE_THRESHOLD - 1 ); $i++) {
            $breaker->failure('steam');
        }

        self::assertTrue($breaker->allow('steam'));
        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('steam'));
    }

    public function test_breaker_opens_after_threshold_consecutive_failures(): void
    {
        $breaker = $this->breaker();

        for ($i = 0; $i < CircuitBreaker::DEFAULT_FAILURE_THRESHOLD; $i++) {
            $breaker->failure('steam');
        }

        self::assertFalse($breaker->allow('steam'));
        self::assertSame(CircuitBreaker::STATE_OPEN, $breaker->state('steam'));

        $this->now += CircuitBreaker::DEFAULT_COOLDOWN_SECONDS - 1;
        self::assertFalse($breaker->allow('steam'));
    }

    public function test_half_open_admits_exactly_one_probe_after_cooldown(): void
    {
        $breaker = $this->breaker();
        $this->open($breaker, 'steam');

        $this->now += CircuitBreaker::DEFAULT_COOLDOWN_SECONDS;

        self::assertSame(CircuitBreaker::STATE_HALF_OPEN, $breaker->state('steam'));
        self::assertTrue($breaker->allow('steam'), 'first caller after cooldown gets the probe');
        self::assertFalse($breaker->allow('steam'), 'second caller is denied while the probe is in flight');
        self::assertSame(CircuitBreaker::STATE_HALF_OPEN, $breaker->state('steam'));
    }

    public function test_probe_success_closes_the_breaker_and_resets_failure_count(): void
    {
        $breaker = $this->breaker();
        $this->open($breaker, 'steam');

        $this->now += CircuitBreaker::DEFAULT_COOLDOWN_SECONDS;
        self::assertTrue($breaker->allow('steam'));

        $breaker->success('steam');

        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('steam'));
        self::assertTrue($breaker->allow('steam'));

        // One new failure does not re-open: the count restarted from zero.
        $breaker->failure('steam');
        self::assertTrue($breaker->allow('steam'));
    }

    public function test_probe_failure_reopens_for_another_cooldown_then_admits_a_new_probe(): void
    {
        $breaker = $this->breaker();
        $this->open($breaker, 'steam');

        $this->now += CircuitBreaker::DEFAULT_COOLDOWN_SECONDS;
        self::assertTrue($breaker->allow('steam'));

        $breaker->failure('steam');

        self::assertSame(CircuitBreaker::STATE_OPEN, $breaker->state('steam'));
        self::assertFalse($breaker->allow('steam'));

        $this->now += CircuitBreaker::DEFAULT_COOLDOWN_SECONDS;
        self::assertTrue($breaker->allow('steam'), 'a fresh probe is admitted after the next cooldown');
    }

    public function test_per_service_config_overrides_defaults(): void
    {
        $breaker = $this->breaker([
            'failure_threshold' => 4,
            'cooldown_seconds' => 30,
            'services' => [
                'discord_bot' => ['failure_threshold' => 2, 'cooldown_seconds' => 10],
            ],
        ]);

        $breaker->failure('discord_bot');
        self::assertTrue($breaker->allow('discord_bot'));
        $breaker->failure('discord_bot');
        self::assertFalse($breaker->allow('discord_bot'), 'service override threshold of 2 reached');

        $this->now += 10;
        self::assertTrue($breaker->allow('discord_bot'), 'service override cooldown of 10s elapsed');

        // Global override (threshold 4) applies to services without an entry.
        for ($i = 0; $i < 4; $i++) {
            $breaker->failure('steam');
        }
        self::assertFalse($breaker->allow('steam'));

        $this->now += 29;
        self::assertFalse($breaker->allow('steam'));
        $this->now += 1;
        self::assertTrue($breaker->allow('steam'));
    }

    public function test_services_are_isolated_and_success_without_state_is_a_noop(): void
    {
        $breaker = $this->breaker();

        $breaker->success('steam');
        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('steam'));

        $this->open($breaker, 'steam');

        self::assertFalse($breaker->allow('steam'));
        self::assertTrue($breaker->allow('discord_bot'), 'failures on one service do not affect another');
        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('discord_bot'));
    }

    private function breaker(array $config = []): CircuitBreaker
    {
        $cache = new ArrayAdapterCacheDriver([], new NullLogger());

        return new CircuitBreaker($cache, $config, fn(): int => $this->now);
    }

    private function open(CircuitBreaker $breaker, string $service): void
    {
        for ($i = 0; $i < CircuitBreaker::DEFAULT_FAILURE_THRESHOLD; $i++) {
            $breaker->failure($service);
        }
    }
}
