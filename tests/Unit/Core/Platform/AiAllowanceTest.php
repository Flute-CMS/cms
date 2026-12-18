<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Ai\AiFailure;
use Flute\Core\Platform\AiAllowance;
use Flute\Core\Platform\AiState;
use PHPUnit\Framework\TestCase;

final class AiAllowanceTest extends TestCase
{
    public function test_a_block_without_a_share_carries_no_budget(): void
    {
        self::assertNull(AiAllowance::fromPayload(['state' => 'ok']));
        self::assertNull(AiAllowance::fromPayload(['used_pct' => 10]));
    }

    public function test_states_map_and_the_share_is_clamped(): void
    {
        self::assertSame(
            AiState::Frozen,
            AiAllowance::fromPayload(['used_pct' => 5, 'state' => 'ok', 'frozen' => true])?->state,
        );
        self::assertSame(
            AiState::Unavailable,
            AiAllowance::fromPayload(['used_pct' => 5, 'state' => 'paused_balance'])?->state,
        );
        self::assertSame(AiState::Ok, AiAllowance::fromPayload(['used_pct' => 5, 'state' => 'something_new'])?->state);
        $free = AiAllowance::fromPayload(['used_pct' => 0, 'state' => 'subscription_required', 'frozen' => true]);
        self::assertSame(AiState::SubscriptionRequired, $free?->state);
        self::assertTrue($free->state->blocks());
        self::assertSame(
            AiFailure::PLAN,
            AiFailure::classify('AI provider (402): Flute AI comes with a paid site plan [ai.subscription_required]'),
        );

        $over = AiAllowance::fromPayload(['used_pct' => 140, 'state' => 'exhausted']);
        self::assertSame(AiState::Exhausted, $over?->state);
        self::assertSame(100.0, $over->usedPct);
        self::assertTrue($over->state->blocks());
        self::assertFalse(AiState::Warn->blocks());
    }

    public function test_cabinet_links_must_be_secure(): void
    {
        $ai = AiAllowance::fromPayload([
            'used_pct' => 85,
            'state' => 'warn',
            'topup_url' => 'http://evil.example/topup',
            'plan_url' => 'https://flute-cms.com/plan',
            'estimate' => ['page_builds' => 2, 'short_tasks' => 18],
        ]);

        self::assertNull($ai->topupUrl);
        self::assertSame('https://flute-cms.com/plan', $ai->planUrl);
        self::assertSame(['page_builds' => 2, 'short_tasks' => 18], $ai->estimate);
    }

    public function test_fast_answers_read_as_bought_or_a_share_of_the_free_tokens_left(): void
    {
        $free = AiAllowance::fromPayload([
            'used_pct' => 10,
            'state' => 'ok',
            'fast_free' => 2_000_000,
            'fast_left' => 1_250_000,
        ]);
        self::assertFalse($free->fast);
        self::assertSame(62, $free->fastLeftPct);

        $bought = AiAllowance::fromPayload(['used_pct' => 10, 'state' => 'ok', 'fast' => true, 'fast_free' => 0]);
        self::assertTrue($bought->fast);
        self::assertNull($bought->fastLeftPct);

        $over = AiAllowance::fromPayload(['used_pct' => 10, 'state' => 'ok', 'fast_free' => 100, 'fast_left' => 500]);
        self::assertSame(100, $over->fastLeftPct);

        self::assertNull(AiAllowance::fromPayload(['used_pct' => 10, 'state' => 'ok'])->fastLeftPct);
    }

    public function test_platform_budget_codes_classify_before_the_generic_quota(): void
    {
        self::assertSame(
            AiFailure::FROZEN,
            AiFailure::classify('AI provider (403): AI is disabled for this site [ai.frozen]'),
        );
        self::assertSame(
            AiFailure::PAUSED,
            AiFailure::classify('AI provider (429): AI usage limit reached [ai.quota_exhausted]'),
        );
        self::assertSame(
            AiFailure::STEPS,
            AiFailure::classify('AI provider (429): too many steps [ai.agent_step_limit]'),
        );
        self::assertSame(AiFailure::UNAVAILABLE, AiFailure::classify('AI provider (503): paused [ai.balance_paused]'));
        self::assertSame(AiFailure::RATE, AiFailure::classify('AI provider (429): slow down [quota.per_minute]'));
        self::assertSame(
            AiFailure::RATE,
            AiFailure::classify(
                'AI provider (429): AI usage limit reached; it resets at the start of the next window [rate_limit_error]',
            ),
        );
    }
}
