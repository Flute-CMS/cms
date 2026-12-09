<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Services\EmailService;

/**
 * Shared vocabulary of the "what do I receive" screen, so the page and its save handler cannot drift apart.
 */
final class NotificationPreferences
{
    /**
     * Channels a user can actually be reached on right now.
     *
     * Mirrors the profile tab: push and telegram are offered only when their service or bot token is set.
     *
     * @return array<string, string> channel key => label translation key
     */
    public static function channels(): array
    {
        $channels = [
            'inapp' => 'admin-notifications.channels.inapp',
            'email' => 'admin-notifications.channels.email',
        ];

        if (!EmailService::isConfigured()) {
            unset($channels['email']);
        }

        if (TelegramNotifier::isConfigured()) {
            $channels['telegram'] = 'admin-notifications.channels.telegram';
        }

        foreach (app(NotificationChannels::class)->all() as $key => $channel) {
            $channels[$key] = $channel->label();
        }

        return $channels;
    }

    /**
     * Enabled templates grouped by module, module key '' meaning core.
     *
     * @return array<string, list<NotificationTemplate>>
     */
    public static function templatesByModule(): array
    {
        $grouped = [];

        foreach (NotificationTemplate::query()->where(['is_enabled' => true])->fetchAll() as $template) {
            $grouped[(string) ( $template->module ?? '' )][] = $template;
        }

        ksort($grouped);

        foreach ($grouped as &$list) {
            usort($list, static fn($a, $b): int => strcmp((string) $a->key, (string) $b->key));
        }

        return $grouped;
    }

    /**
     * Channels a template can actually deliver on, intersected with what the
     * installation supports. Empty template channels mean in-app only.
     *
     * @return list<string>
     */
    public static function templateChannels(NotificationTemplate $template): array
    {
        $channels = app(NotificationChannels::class)->of($template) ?: ['inapp'];

        return array_values(array_intersect($channels, array_keys(self::channels())));
    }

    /**
     * Switch name for a template/channel pair. Dots are not valid in a PHP
     * request-array key path, so template keys travel with `__` separators.
     */
    public static function templateInputName(string $templateKey, string $channel): string
    {
        return 'tpl_' . str_replace('.', '__', $templateKey) . '_' . $channel;
    }

    public static function channelInputName(string $channel): string
    {
        return 'channel_' . $channel;
    }

    public static function alertInputName(string $prefKey): string
    {
        return 'alert_' . str_replace('.', '__', $prefKey);
    }

    /** A channel this user cannot be reached on right now (switched off for the site, nothing linked): its switch is locked and keeps the stored value. */
    public static function unreachable(string $key, ?User $user): bool
    {
        $channel = app(NotificationChannels::class)->get($key);

        return $channel !== null && ( $user === null || !$channel->available($user) );
    }

    public static function settingFor(?User $user): UserNotificationSetting
    {
        $setting = $user !== null ? UserNotificationSetting::findOne(['user_id' => $user->id]) : null;

        if (!$setting) {
            $setting = new UserNotificationSetting();
            if ($user !== null) {
                $setting->user = $user;
            }
        }

        return $setting;
    }
}
