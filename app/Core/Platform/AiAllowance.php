<?php

declare(strict_types = 1);

namespace Flute\Core\Platform;

use DateTimeImmutable;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Security\EntitlementVerifier;

/**
 * The site's monthly AI budget as the last signed platform answer put it: a share used, never a count.
 * Buying more or changing the plan happens in the cabinet; the engine only links there.
 */
final class AiAllowance
{
    /**
     * @param ?array{page_builds: int, short_tasks: int} $estimate roughly what the rest of the budget still buys
     * @param bool $fast fast answers bought for this period
     * @param ?int $fastLeftPct share of the free fast answers left this month; null when the site gets none
     */
    public function __construct(
        public readonly AiState $state,
        public readonly float $usedPct,
        public readonly ?DateTimeImmutable $resetsAt,
        public readonly ?string $topupUrl,
        public readonly ?string $planUrl,
        public readonly ?array $estimate = null,
        public readonly bool $fast = false,
        public readonly ?int $fastLeftPct = null,
    ) {
    }

    /** @param array<array-key, mixed> $ai the `ai` block of a verified payload; null when it carries no budget */
    public static function fromPayload(array $ai): ?self
    {
        if (!is_numeric($ai['used_pct'] ?? null) || !is_string($ai['state'] ?? null)) {
            return null;
        }

        // A site without a paid plan comes frozen too, for gateways that predate the state: the plan is the reason.
        $state = match (true) {
            $ai['state'] === 'subscription_required' => AiState::SubscriptionRequired,
            ( $ai['frozen'] ?? false ) === true, $ai['state'] === 'frozen' => AiState::Frozen,
            $ai['state'] === 'paused_balance', $ai['state'] === 'unavailable' => AiState::Unavailable,
            default => AiState::tryFrom($ai['state']) ?? AiState::Ok,
        };
        $estimate = is_array($ai['estimate'] ?? null) ? $ai['estimate'] : [];
        $fastFree = is_int($ai['fast_free'] ?? null) ? $ai['fast_free'] : 0;
        $fastLeft = is_int($ai['fast_left'] ?? null) ? $ai['fast_left'] : 0;

        return new self(
            state: $state,
            usedPct: max(0.0, min(100.0, (float) $ai['used_pct'])),
            resetsAt: EntitlementVerifier::date($ai['resets_at'] ?? null),
            topupUrl: self::link($ai['topup_url'] ?? null),
            planUrl: self::link($ai['plan_url'] ?? null),
            estimate: is_int($estimate['page_builds'] ?? null) && is_int($estimate['short_tasks'] ?? null)
                ? ['page_builds' => $estimate['page_builds'], 'short_tasks' => $estimate['short_tasks']]
                : null,
            fast: ( $ai['fast'] ?? false ) === true,
            fastLeftPct: $fastFree > 0 ? (int) floor(( max(0, min($fastLeft, $fastFree)) * 100 ) / $fastFree) : null,
        );
    }

    private static function link(mixed $url): ?string
    {
        return is_string($url) && $url !== '' && PlatformClient::isSecureUrl($url) ? $url : null;
    }
}
