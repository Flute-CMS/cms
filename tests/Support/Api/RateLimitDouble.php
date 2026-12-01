<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use DateTimeImmutable;

/**
 * Duck-typed RateLimit for RateLimiterMiddleware (read via method_exists), independent of the limiter's clock.
 */
final class RateLimitDouble
{
    public function __construct(
        private int $limit = 60,
        private int $remaining = 0,
        private int $retryInSeconds = 30,
        private string $policy = 'fixed_window',
    ) {
    }

    public function isAccepted(): bool
    {
        return false;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getRemainingTokens(): int
    {
        return $this->remaining;
    }

    public function getPolicy(): string
    {
        return $this->policy;
    }

    public function getRetryAfter(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . ( time() + $this->retryInSeconds ));
    }
}
