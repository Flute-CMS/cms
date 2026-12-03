<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

use Flute\Core\Platform\ModuleEntitlements;

/**
 * Kind of a failed provider call: quota stops the run, rate and transient retry, request is repaired once.
 *
 * Auth: never echoed back, its message can quote part of the key.
 *
 * Quota is checked before rate on purpose: OpenAI answers a spent quota with a
 * 429 whose code is `insufficient_quota`. The platform's own refusals (frozen, budget spent,
 * paused, AI processing switched off) come first: none of them is retried and none is the customer's key or provider.
 */
final class AiFailure
{
    public const QUOTA = 'quota';

    public const RATE = 'rate';

    public const AUTH = 'auth';

    public const TRANSIENT = 'transient';

    public const REQUEST = 'request';

    public const OTHER = 'other';

    public const FROZEN = 'frozen';

    public const PLAN = 'plan';

    public const PAUSED = 'paused';

    public const UNAVAILABLE = 'unavailable';

    public const STEPS = 'steps';

    public const CONSENT = 'consent';

    private const PATTERNS = [
        self::CONSENT => ['ai.consent_withdrawn', 'identity.ai_processing_off'],
        self::PLAN => ['ai.subscription_required', 'comes with a paid site plan'],
        self::FROZEN => ['ai.frozen', 'disabled for this site'],
        self::STEPS => ['ai.agent_step_limit'],
        self::PAUSED => [
            'ai.quota_exhausted',
            'ai usage limit reached',
            'quota.exceeded',
            'quota.per_month',
            'quota.month_requests',
        ],
        self::UNAVAILABLE => [
            'ai.balance_paused',
            'ai.temporarily_unavailable',
            'ai.no_provider',
            'kill_switch',
            'ai is temporarily disabled',
            'ai is disabled globally',
            'paused for all sites',
        ],
        self::QUOTA => [
            'insufficient_quota',
            'quota',
            'credit',
            'billing',
            'payment required',
            '(402)',
            'insufficient balance',
            'insufficient funds',
            'balance is too low',
        ],
        self::RATE => ['rate limit', 'rate_limit', 'too many requests', '429'],
        self::AUTH => [
            '(401)',
            '(403)',
            'invalid api key',
            'incorrect api key',
            'invalid x-api-key',
            'authentication',
            'unauthorized',
            'permission_error',
        ],
        self::TRANSIENT => [
            'timeout',
            'timed out',
            'connection',
            'curl',
            'network',
            'temporarily',
            'overloaded',
            '(500)',
            '(502)',
            '(503)',
            '(504)',
            'stream error',
        ],
        self::REQUEST => ['(400)', '(404)', '(413)', '(422)'],
    ];

    public static function classify(\Throwable|string $failure): string
    {
        // By name: the analyser does not see vendor classes.
        if ($failure instanceof \Throwable && is_a($failure, 'GuzzleHttp\\Exception\\ConnectException')) {
            return self::TRANSIENT;
        }

        $message = mb_strtolower($failure instanceof \Throwable ? $failure->getMessage() : $failure);

        // The platform's per-minute and per-day caps say "quota" but pass within the hour.
        if (
            str_contains($message, 'quota.per_minute')
            || str_contains($message, 'quota.per_day')
            || str_contains($message, 'next window')
        ) {
            return self::RATE;
        }

        foreach (self::PATTERNS as $kind => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($message, $needle)) {
                    return (string) $kind;
                }
            }
        }

        return $failure instanceof \Throwable && is_a($failure, 'GuzzleHttp\\Exception\\ServerException')
            ? self::TRANSIENT
            : self::OTHER;
    }

    /** What the admin reads for a refusal of the platform's AI, null for any other kind. */
    public static function notice(string $kind): ?string
    {
        return match ($kind) {
            self::FROZEN => __('admin.shell.ai.err_frozen'),
            self::CONSENT => __('admin.shell.ai.err_consent'),
            self::PLAN => __('admin.shell.ai.err_plan'),
            self::UNAVAILABLE => __('admin.shell.ai.err_unavailable'),
            self::STEPS => __('admin.shell.ai.err_steps'),
            self::PAUSED => self::pausedNotice(),
            default => null,
        };
    }

    private static function pausedNotice(): string
    {
        try {
            $until = app(ModuleEntitlements::class)->ai()?->resetsAt;
        } catch (\Throwable) {
            $until = null;
        }

        return (
            $until === null
                ? __('admin.shell.ai.err_paused_soon')
                : __('admin.shell.ai.err_paused', ['date' => carbon($until)->translatedFormat('j F')])
        );
    }
}
