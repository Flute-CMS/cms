<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations;

use DateTimeImmutable;

final class ExternalResult
{
    public const FRESH = 'fresh';

    public const STALE = 'stale';

    public const MISSING = 'missing';

    public const UNAVAILABLE = 'unavailable';

    /**
     * @param array<array-key, mixed>|null $data decoded answer (`['value' => …]` from a scalar service); null when
     *                                           missing or unavailable
     * @param ?DateTimeImmutable $fetchedAt when the data really left the service
     * @param ?string $reason unavailable only: not_configured | circuit_open | ip_limited | rate_limited |
     *                        limiter_unavailable | busy | timeout | http_5xx | http_4xx | bad_response |
     *                        too_large | empty_response | key_rejected
     */
    public function __construct(
        public readonly string $status,
        public readonly ?array $data = null,
        public readonly ?DateTimeImmutable $fetchedAt = null,
        public readonly ?string $reason = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->status === self::FRESH || $this->status === self::STALE;
    }

    public function isStale(): bool
    {
        return $this->status === self::STALE;
    }
}
