<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Support;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Scheduler\TaskScheduler;
use Throwable;

/**
 * One read of the site bot state, shared by the wizard and the Notifications row so both agree.
 */
final class TelegramState
{
    public const URL = '/admin/telegram';

    public static function connected(): bool
    {
        return TelegramNotifier::isConfigured() && TelegramNotifier::botUsername() !== '';
    }

    public static function bot(): string
    {
        return TelegramNotifier::botUsername();
    }

    /** '' (not configured yet) | 'webhook' | 'polling' */
    public static function updates(): string
    {
        $mode = (string) config('app.telegram_updates', '');

        return in_array($mode, ['webhook', 'polling'], true) ? $mode : '';
    }

    public static function cronStale(): bool
    {
        return app(TaskScheduler::class)->isCronStale();
    }

    public static function login(): ?SocialNetwork
    {
        return SocialNetwork::findOne(['key' => 'Telegram']);
    }

    public static function loginEnabled(): bool
    {
        return (bool) self::login()?->enabled;
    }

    /** The signed-in admin's own chat: 'linked' | 'pending' (clicked, no Start) | 'none'. */
    public static function me(): string
    {
        $user = user()->getCurrentUser();
        if ($user === null) {
            return 'none';
        }

        try {
            if (TelegramNotifier::chatIdFor($user) !== null) {
                return 'linked';
            }
        } catch (Throwable) {
            return 'none';
        }

        return app(TelegramLinks::class)->pending($user->id) ? 'pending' : 'none';
    }

    /** One status line: [tone, text key] for the done step and the settings row. */
    public static function health(): array
    {
        return match (true) {
            self::updates() === '' => ['warning', 'admin-telegram.done.unconfigured'],
            self::updates() === 'polling' && self::cronStale() => ['warning', 'admin-telegram.done.cron_stale'],
            default => ['success', 'admin-telegram.done.' . self::updates()],
        };
    }

    public static function stepUrl(string $step): string
    {
        return (string) url(self::URL . '?step=' . $step);
    }
}
