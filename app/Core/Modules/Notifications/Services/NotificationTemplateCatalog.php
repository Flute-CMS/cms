<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Services\EmailService;
use Throwable;

class NotificationTemplateCatalog
{
    public function getComponentTypes(): array
    {
        return [
            'text' => [
                'name' => __('admin-notifications.components.text'),
                'icon' => 'sl.linear.text',
                'fields' => ['content'],
            ],
            'header' => [
                'name' => __('admin-notifications.components.header'),
                'icon' => 'tb.outline.heading',
                'fields' => ['icon', 'iconColor', 'badge'],
            ],
            'actions' => [
                'name' => __('admin-notifications.components.actions'),
                'icon' => 'sl.linear.cursor',
                'fields' => ['buttons'],
            ],
            'progress' => [
                'name' => __('admin-notifications.components.progress'),
                'icon' => 'sl.linear.chart-2',
                'fields' => ['current', 'max', 'label'],
            ],
            'rewards' => [
                'name' => __('admin-notifications.components.rewards'),
                'icon' => 'sl.linear.gift',
                'fields' => ['items'],
            ],
            'countdown' => [
                'name' => __('admin-notifications.components.countdown'),
                'icon' => 'sl.linear.stopwatch',
                'fields' => ['expiresAt', 'label'],
            ],
            'code' => [
                'name' => __('admin-notifications.components.code'),
                'icon' => 'sl.linear.code',
                'fields' => ['code', 'copyable'],
            ],
            'image' => [
                'name' => __('admin-notifications.components.image'),
                'icon' => 'sl.linear.gallery',
                'fields' => ['src', 'alt'],
            ],
            'user' => [
                'name' => __('admin-notifications.components.user'),
                'icon' => 'sl.linear.user',
                'fields' => ['userId', 'showAvatar', 'showName'],
            ],
            'divider' => [
                'name' => __('admin-notifications.components.divider'),
                'icon' => 'tb.outline.minus',
                'fields' => [],
            ],
            'callout' => [
                'name' => __('admin-notifications.components.callout'),
                'icon' => 'sl.linear.info-circle',
                'fields' => ['content', 'type'],
            ],
            'stats' => [
                'name' => __('admin-notifications.components.stats'),
                'icon' => 'sl.linear.graph-up',
                'fields' => ['items'],
            ],
        ];
    }

    public function getButtonActionTypes(): array
    {
        return [
            'navigate' => __('admin-notifications.actions.navigate'),
            'api' => __('admin-notifications.actions.api'),
            'modal' => __('admin-notifications.actions.modal'),
            'copy' => __('admin-notifications.actions.copy'),
            'download' => __('admin-notifications.actions.download'),
            'dismiss' => __('admin-notifications.actions.dismiss'),
            'external' => __('admin-notifications.actions.external'),
        ];
    }

    public function getLayoutTypes(): array
    {
        return [
            'standard' => __('admin-notifications.layouts.standard'),
            'card' => __('admin-notifications.layouts.card'),
            'hero' => __('admin-notifications.layouts.hero'),
            'compact' => __('admin-notifications.layouts.compact'),
        ];
    }

    public function getChannels(): array
    {
        $channels = [
            'inapp' => [
                'name' => __('admin-notifications.channels.inapp'),
                'icon' => 'sl.linear.bell',
                'enabled' => true,
            ],
            'email' => [
                'name' => __('admin-notifications.channels.email'),
                'icon' => 'sl.linear.letter',
                'enabled' => EmailService::isConfigured(),
            ],
            'telegram' => [
                'name' => __('admin-notifications.channels.telegram'),
                'icon' => 'si.brands.telegram',
                'enabled' => TelegramNotifier::isConfigured(),
            ],
            'push' => [
                'name' => __('admin-notifications.channels.push'),
                'icon' => 'sl.linear.smartphone',
                'enabled' => $this->isPushServiceAvailable(),
            ],
        ];

        foreach (app(NotificationChannels::class)->all() as $key => $channel) {
            $channels[$key] = [
                'name' => __($channel->label()),
                'icon' => $channels[$key]['icon'] ?? 'sl.linear.plain',
                'enabled' => true,
            ];
        }

        return $channels;
    }

    protected function isPushServiceAvailable(): bool
    {
        try {
            return app()->has('push.service');
        } catch (Throwable) {
            return false;
        }
    }
}
