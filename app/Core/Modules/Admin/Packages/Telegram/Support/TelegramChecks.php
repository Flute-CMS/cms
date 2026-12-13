<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Support;

use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;

/**
 * Runs the bot setup on POST only (it writes profile and webhook); the outcome is kept for the Check step.
 */
final class TelegramChecks
{
    private const KEY = 'telegram.setup.result';

    private const T = 'admin-telegram.setup.';

    /** @return array{bot: ?string, profile: ?string, updates: string, webhook_error: ?string, webhook_lag: ?string} */
    public static function run(): array
    {
        $site = (string) config('app.name', '');

        try {
            $result =
                ['bot' => null]
                + app(TelegramSetup::class)->configure(
                    $site,
                    __('profile.telegram.bot.description', [':site' => $site]),
                    __('profile.telegram.bot.command'),
                );
        } catch (TelegramApiException $e) {
            $result = [
                'bot' => self::message($e),
                'profile' => null,
                'updates' => (string) config('app.telegram_updates', ''),
                'webhook_error' => null,
                'webhook_lag' => null,
            ];
        }

        cache()->set(self::KEY, $result, 30 * 86400);

        return $result;
    }

    public static function forget(): void
    {
        cache()->delete(self::KEY);
    }

    public static function message(TelegramApiException $e): string
    {
        return (
            $e->reason === TelegramApiException::API
                ? __('admin-telegram.errors.api', [':message' => $e->getMessage()])
                : __(
                    'admin-telegram.errors.'
                    . (
                        $e->reason === TelegramApiException::NETWORK && config('app.telegram_proxy', '') !== ''
                            ? 'network_proxy'
                            : $e->reason
                    ),
                )
        );
    }

    /** @return list<array<string, mixed>> */
    public static function rows(): array
    {
        $result = cache()->get(self::KEY);
        if (!is_array($result)) {
            return [['label' => __(self::T . 'not_checked'), 'status' => 'skip']];
        }

        if ($result['bot'] !== null) {
            return [['label' => __(self::T . 'bot_fail'), 'status' => 'fail', 'detail' => $result['bot']]];
        }

        $url = (string) url(TelegramSetup::WEBHOOK_PATH);
        $rows = [
            ['label' => __(self::T . 'bot_ok', [':bot' => TelegramState::bot()]), 'status' => 'ok'],
            [
                'label' => __(self::T . 'profile'),
                'status' => $result['profile'] === null ? 'ok' : 'warn',
                'detail' => $result['profile'],
            ],
        ];

        // The poll switches an upgraded site off its webhook by itself; the check stored before that is out of date.
        if ($result['updates'] === 'webhook' && TelegramState::updates() === 'webhook') {
            $lag = $result['webhook_lag'] ?? null;
            $rows[] = is_string($lag)
                ? [
                    'label' => __(self::T . 'webhook'),
                    'status' => 'warn',
                    'detail' => __(self::T . 'webhook_lag', [':url' => $url, ':message' => $lag]),
                ]
                : ['label' => __(self::T . 'webhook'), 'status' => 'ok'];

            return $rows;
        }

        $rows[] = [
            'label' => __(self::T . 'polling'),
            'status' => 'ok',
            'detail' => $result['webhook_error'] !== null
                ? __(self::T . 'webhook_failed', [':url' => $url, ':message' => $result['webhook_error']])
                : __(self::T . ( config('app.telegram_proxy', '') !== '' ? 'polling_proxy' : 'polling_why' ), [
                    ':url' => $url,
                ]),
        ];
        $failure = TelegramState::pollFailure();
        $rows[] = match (true) {
            TelegramState::cronStale() => [
                'label' => __(self::T . 'cron_stale'),
                'status' => 'fail',
                'detail' => __(self::T . 'cron_how'),
            ],
            $failure !== null => [
                'label' => __(self::T . 'poll_failed', [':time' => $failure['at']]),
                'status' => 'fail',
                'detail' => $failure['error'],
            ],
            default => ['label' => __(self::T . 'cron_ok'), 'status' => 'ok'],
        };

        return $rows;
    }
}
