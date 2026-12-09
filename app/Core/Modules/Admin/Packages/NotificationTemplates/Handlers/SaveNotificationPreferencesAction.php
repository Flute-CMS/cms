<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Support\NotificationPreferences;
use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\Support\AdminAlertPrefs;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/** Persists the admin's own notification switches. Keys absent from the form were never rendered, so they keep their stored value. */
final class SaveNotificationPreferencesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $user = user()->getCurrentUser();

        if ($user === null) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        $channels = NotificationPreferences::channels();

        if ($channels === []) {
            return ActionResult::make()->toast(__('admin-notifications.prefs.no_channels'), 'error');
        }

        try {
            $setting = NotificationPreferences::settingFor($user);

            $channelSettings = [];
            foreach (array_keys($channels) as $channel) {
                $channelSettings[$channel] = NotificationPreferences::unreachable($channel, $user)
                    ? $setting->isChannelEnabled($channel)
                    : $this->flag($ctx, NotificationPreferences::channelInputName($channel));
            }

            $templateSettings = $setting->getTemplateSettings();

            foreach (array_keys(AdminAlertPrefs::all()) as $prefKey) {
                $templateSettings[$prefKey] = [
                    AdminAlertPrefs::CHANNEL => $this->flag($ctx, NotificationPreferences::alertInputName($prefKey)),
                ];
            }

            foreach (NotificationPreferences::templatesByModule() as $templates) {
                foreach ($templates as $template) {
                    $key = (string) $template->key;
                    $overrides = [];

                    foreach (NotificationPreferences::templateChannels($template) as $channel) {
                        $overrides[$channel] = NotificationPreferences::unreachable($channel, $user)
                            ? $setting->isTemplateChannelEnabled($key, $channel)
                            : $this->flag($ctx, NotificationPreferences::templateInputName($key, $channel));
                    }

                    if ($overrides !== []) {
                        $templateSettings[$key] = $overrides;
                    }
                }
            }

            $setting->setChannelSettings($channelSettings);
            $setting->setTemplateSettings($templateSettings);
            $setting->save();

            ( new UserAuditRecorder() )->notificationTemplatesUpdated($user);
        } catch (Throwable $e) {
            logs()->error($e);

            // The reason is only in the log file, so the toast links straight to it.
            return ActionResult::make()->toastWithAction(
                __('def.action_failed'),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-notifications.prefs.saved'), 'success')
            ->markClean('notification-preferences-form')
            ->withDedicatedAudit();
    }

    private function flag(PageContext $ctx, string $name): bool
    {
        $value = $ctx->input($name);

        return $value === '1' || $value === 'on' || $value === true || $value === 1;
    }
}
