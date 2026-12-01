<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Throwable;

/**
 * Opt-out keys for the panel's own alerts, stored as pseudo-template keys in UserNotificationSetting.template_settings.
 */
final class AdminAlertPrefs
{
    public const UPDATES = 'admin.alert.updates';
    public const ATTENTION = 'admin.alert.attention';

    public const CHANNEL = 'inapp';

    /**
     * @return array<string, string> pref key => label translation key
     */
    public static function all(): array
    {
        return [
            self::UPDATES => 'admin-notifications.prefs.alerts.updates',
            self::ATTENTION => 'admin-notifications.prefs.alerts.attention',
        ];
    }

    /**
     * Reads raw blobs so the sweep is one query. A user with no row (or an unreadable one) stays opted in.
     *
     * @param list<int> $userIds
     * @return list<int>
     */
    public static function filterRecipients(array $userIds, string $prefKey): array
    {
        if ($userIds === []) {
            return [];
        }

        try {
            $rows = db()
                ->select('user_id', 'channel_settings', 'template_settings')
                ->from('user_notification_settings')
                ->where('user_id', 'IN', new Parameter($userIds))
                ->fetchAll();
        } catch (Throwable $e) {
            logs()->warning('Admin alert preference lookup failed: ' . $e->getMessage());

            return $userIds;
        }

        $optedOut = [];

        foreach ($rows as $row) {
            $setting = new UserNotificationSetting();
            $setting->channel_settings = self::decode($row['channel_settings'] ?? null);
            $setting->template_settings = self::decode($row['template_settings'] ?? null);

            if (!$setting->isTemplateChannelEnabled($prefKey, self::CHANNEL)) {
                $optedOut[(int) $row['user_id']] = true;
            }
        }

        return array_values(array_filter($userIds, static fn(int $id): bool => !isset($optedOut[$id])));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
