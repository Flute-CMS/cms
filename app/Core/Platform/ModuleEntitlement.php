<?php

declare(strict_types = 1);

namespace Flute\Core\Platform;

use DateTimeImmutable;

/**
 * What this installation may use of one module, as the platform last said.
 */
final class ModuleEntitlement
{
    /**
     * @param bool $licensed the module is bought or its subscription runs
     * @param ?DateTimeImmutable $until when the subscription period ends; null = no end
     * @param list<string> $features
     * @param array<string, int> $limits quotas of the period by key
     * @param bool $stale the platform has not confirmed this since a check was due
     * @param bool $subscribed licensed by the plan of the site, gone once the plan ends
     */
    public function __construct(
        public readonly bool $licensed = false,
        public readonly ?DateTimeImmutable $until = null,
        public readonly array $features = [],
        public readonly array $limits = [],
        public readonly bool $stale = false,
        public readonly bool $subscribed = false,
    ) {
    }

    public function has(string $feature): bool
    {
        return $this->licensed && in_array($feature, $this->features, true);
    }

    public function limit(string $key): ?int
    {
        return $this->licensed ? $this->limits[$key] ?? null : null;
    }
}
