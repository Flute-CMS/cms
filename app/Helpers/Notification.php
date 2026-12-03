<?php

use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

if (!function_exists('notification')) {
    function notification(): NotificationService
    {
        return app(NotificationService::class);
    }
}

if (!function_exists('notification_templates')) {
    function notification_templates(): NotificationTemplateService
    {
        return app(NotificationTemplateService::class);
    }
}

if (!function_exists('notify')) {
    /**
     * Send a notification using a template.
     * @param string $templateKey The template key (e.g., 'example.purchase_success')
     * @param \Flute\Core\Database\Entities\User $user The user to notify
     * @param array $data Variables to substitute in the template
     * @param array|null $channels Override channels (optional)
     * @return bool
     */
    function notify(string $templateKey, $user, array $data = [], ?array $channels = null): bool
    {
        return notification_templates()->send($templateKey, $user, $data, $channels);
    }
}
