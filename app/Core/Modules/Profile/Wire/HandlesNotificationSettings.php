<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\Packages\NotificationTemplates\Support\NotificationPreferences;
use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Notifications\NotificationChannels;

/**
 * Notification-channel + per-template settings for the profile-edit surface.
 *
 * Composed into {@see ProfileEditSurface}; user() is the live session, and the helpers resolve in the surface namespace as on the host.
 */
trait HandlesNotificationSettings
{
    public function saveChannels(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();
        $setting = $this->getOrCreateNotificationSetting($user);
        $availableChannels = $this->availableChannels();

        $channels = [];
        foreach (array_keys($availableChannels) as $channelKey) {
            $value = $context->input('channel_' . $channelKey);
            $channels[$channelKey] = $value === '1' || $value === 'on' || $value === true;
        }

        $setting->setChannelSettings($channels);
        $setting->save();

        $locale = $context->input('locale');
        if (is_string($locale) && $user !== null) {
            $user->locale = in_array($locale, LocaleText::locales(), true) ? $locale : null;
            $user->saveOrFail();
        }

        ( new UserAuditRecorder() )->notificationChannelsUpdated($user);

        return ActionResult::make()->toast(__('profile.edit.notifications.save_success'))->withDedicatedAudit();
    }

    public function saveTemplates(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();
        $setting = $this->getOrCreateNotificationSetting($user);
        $availableChannels = $this->availableChannels();

        $templates = NotificationTemplate::query()->where(['is_enabled' => true])->fetchAll();

        $templateSettings = [];

        foreach ($templates as $template) {
            $templateChannels = app(NotificationChannels::class)->of($template);
            if (empty($templateChannels)) {
                $templateChannels = ['inapp'];
            }

            $overrides = [];
            foreach ($templateChannels as $channel) {
                if (!isset($availableChannels[$channel])) {
                    continue;
                }

                $paramName = 'tpl_' . str_replace('.', '__', $template->key) . '_' . $channel;
                $value = $context->input($paramName);
                $overrides[$channel] = $value === '1' || $value === 'on' || $value === true;
            }

            if (!empty($overrides)) {
                $templateSettings[$template->key] = $overrides;
            }
        }

        $setting->setTemplateSettings($templateSettings);
        $setting->save();

        ( new UserAuditRecorder() )->notificationTemplatesUpdated($user);

        return ActionResult::make()->toast(__('profile.edit.notifications.save_success'))->withDedicatedAudit();
    }

    private function getOrCreateNotificationSetting(User $user): UserNotificationSetting
    {
        $setting = UserNotificationSetting::findOne(['user_id' => $user->id]);

        if (!$setting) {
            $setting = new UserNotificationSetting();
            $setting->user = $user;
        }

        return $setting;
    }

    /**
     * @return array<string, true>
     */
    private function availableChannels(): array
    {
        return array_fill_keys(array_keys(NotificationPreferences::channels()), true);
    }
}
