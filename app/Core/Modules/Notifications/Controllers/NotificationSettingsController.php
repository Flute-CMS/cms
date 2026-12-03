<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Controllers;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Put;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

#[Route('/api/notifications')]
#[Middleware(['auth', 'site_mode:notifications', 'csrf'])]
class NotificationSettingsController extends BaseController
{
    #[Get('/settings')]
    public function getSettings(): JsonResponse
    {
        $currentUser = user()->getCurrentUser();
        $setting = UserNotificationSetting::findOne(['user_id' => $currentUser->id]);

        return $this->json([
            'channels' => $setting ? $setting->getChannelSettings() : [],
            'templates' => $setting ? $setting->getTemplateSettings() : [],
            'sound' => $setting?->sound,
            'mention_sound' => $setting?->mention_sound,
        ]);
    }

    #[Put('/settings/sound')]
    public function saveSoundSettings(FluteRequest $request): Response
    {
        $currentUser = user()->getCurrentUser();
        $setting = UserNotificationSetting::findOne(['user_id' => $currentUser->id]);

        if (!$setting) {
            $setting = new UserNotificationSetting();
            $setting->user = $currentUser;
        }

        $posted = 0;
        foreach (['sound', 'mention_sound'] as $field) {
            $value = $request->input($field);
            if ($value === null) {
                continue;
            }
            $on = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($on === null) {
                return $this->error(__('def.invalid_data'), 422);
            }
            $setting->{$field} = $on;
            $posted++;
        }

        if ($posted === 0) {
            return $this->error(__('def.invalid_data'), 422);
        }

        $setting->save();

        return $this->success();
    }

    #[Put('/settings/channels')]
    public function saveChannelSettings(FluteRequest $request): Response
    {
        $currentUser = user()->getCurrentUser();
        $setting = UserNotificationSetting::findOne(['user_id' => $currentUser->id]);

        if (!$setting) {
            $setting = new UserNotificationSetting();
            $setting->user = $currentUser;
        }

        $channels = $request->input('channels', []);

        if (!is_array($channels)) {
            return $this->error(__('def.invalid_data'), 422);
        }

        $setting->setChannelSettings($channels);
        $setting->save();

        return $this->success();
    }

    #[Put('/settings/templates')]
    public function saveTemplateSettings(FluteRequest $request): Response
    {
        $currentUser = user()->getCurrentUser();
        $setting = UserNotificationSetting::findOne(['user_id' => $currentUser->id]);

        if (!$setting) {
            $setting = new UserNotificationSetting();
            $setting->user = $currentUser;
        }

        $templates = $request->input('templates', []);

        if (!is_array($templates)) {
            return $this->error(__('def.invalid_data'), 422);
        }

        foreach (array_keys($templates) as $key) {
            $template = NotificationTemplate::findOne(['key' => $key]);
            if (!$template) {
                return $this->error(__('def.not_found'), 404);
            }
        }

        $setting->setTemplateSettings($templates);
        $setting->save();

        return $this->success();
    }
}
