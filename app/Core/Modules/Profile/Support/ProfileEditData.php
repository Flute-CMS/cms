<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Support;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\DevicesCard;

/**
 * What the profile-edit views print, read once here: the tabs and the `profile.edit` fragments hand it to the views.
 */
final class ProfileEditData
{
    /** @return list<SocialNetwork> */
    public static function socials(): array
    {
        return array_values([...SocialNetwork::findAll(['enabled' => 1])]);
    }

    public static function devices(User $user): string
    {
        return (string) ( new DevicesCard() )->getContent($user);
    }

    /**
     * @return array{
     *   channelSettings: array<string, mixed>,
     *   templateSettings: array<string, mixed>,
     *   availableChannels: array<string, array<string, mixed>>,
     *   groupedTemplates: array<string, list<NotificationTemplate>>,
     *   locales: array<string, string>,
     *   localeFlags: array<string, string>
     * }
     */
    public static function notifications(User $user): array
    {
        $setting = UserNotificationSetting::findOne(['user_id' => $user->id]);

        $locales = ['' => __('profile.edit.notifications.language_site')];
        $flags = [];
        foreach (LocaleText::locales() as $locale) {
            $locales[$locale] = __('langs.' . $locale);
            $flags[$locale] = LocaleText::flag($locale);
        }

        return [
            'channelSettings' => $setting ? $setting->getChannelSettings() : [],
            'templateSettings' => $setting ? $setting->getTemplateSettings() : [],
            'availableChannels' => self::channels($user),
            'groupedTemplates' => self::templates(),
            'locales' => count($locales) > 2 ? $locales : [],
            'localeFlags' => array_filter($flags),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function channels(User $user): array
    {
        $channels = [
            'inapp' => [
                'name' => __('profile.edit.notifications.channels.inapp'),
                'icon' => 'sl.linear.bell',
                'description' => __('profile.edit.notifications.channels.inapp_desc'),
            ],
            'email' => [
                'name' => __('profile.edit.notifications.channels.email'),
                'icon' => 'sl.linear.letter',
                'description' => __('profile.edit.notifications.channels.email_desc'),
            ],
        ];
        if (empty(config('mail.smtp')) || empty(config('mail.host'))) {
            unset($channels['email']);
        }

        if (TelegramNotifier::isConfigured()) {
            $chat = TelegramLinks::chatFor($user);
            $state = TelegramNotifier::chatIdFor($user) !== null
                ? 'linked'
                : ( app(TelegramLinks::class)->pending($user->id) ? 'pending' : 'none' );
            $channels['telegram'] = [
                'name' => __('profile.edit.notifications.channels.telegram'),
                'icon' => 'si.brands.telegram',
                'description' => __('profile.telegram.profile.' . $state, [
                    ':account' => $chat?->username ? ' @' . $chat->username : '',
                ]),
                'telegram' => ['state' => $state, 'unlink' => $chat !== null],
            ];
        }

        foreach (app(NotificationChannels::class)->all() as $key => $channel) {
            if ($channel->available($user)) {
                $channels[$key] = [
                    'name' => __($channel->label()),
                    'icon' => 'sl.linear.plain',
                    'description' => '',
                ];
            }
        }

        return $channels;
    }

    /** @return array<string, list<NotificationTemplate>> core first, then modules by key */
    private static function templates(): array
    {
        $grouped = [];
        foreach (NotificationTemplate::query()
            ->where(['is_enabled' => true])
            ->orderBy('module', 'ASC')
            ->orderBy('priority', 'ASC')
            ->fetchAll() as $template) {
            $grouped[$template->module ?? 'core'][] = $template;
        }
        uksort($grouped, static function ($a, $b): int {
            if ($a === 'core') {
                return -1;
            }
            if ($b === 'core') {
                return 1;
            }

            return strcmp((string) $a, (string) $b);
        });

        return $grouped;
    }
}
