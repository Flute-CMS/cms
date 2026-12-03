<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth;

final class HealthResult
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /** @param array<string, scalar|null> $details numbers an operator wants beside the status; never secrets */
    private function __construct(
        public readonly string $status,
        public readonly string $message = '',
        public readonly array $details = [],
    ) {
    }

    /** @param array<string, scalar|null> $details */
    public static function ok(string $message = '', array $details = []): self
    {
        return new self(self::OK, $message, $details);
    }

    /**
     * @param array<string, scalar|null> $details
     */
    public static function warn(string $message, array $details = []): self
    {
        return new self(self::WARN, $message, $details);
    }

    /**
     * Does not work: `/health/deep` answers 503.
     *
     * @param array<string, scalar|null> $details
     */
    public static function fail(string $message, array $details = []): self
    {
        return new self(self::FAIL, $message, $details);
    }
}
