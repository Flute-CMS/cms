<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

final class ShellNotifications extends ShellBlock
{
    protected static function name(): string
    {
        return 'notifications';
    }

    protected static function icon(): string
    {
        return 'sl.linear.bell';
    }

    protected static function region(): string
    {
        return 'end';
    }

    public static function shown(array $settings, string $variant): bool
    {
        return (
            user()->isLoggedIn()
            && (bool) config('app.notifications_enabled', true)
            && ( !config('app.maintenance_mode') || user()->can('admin.pages') )
        );
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(
            ids: ['notification-dot'],
            hooks: ['data-notification-toggle'],
            optional: [
                'data-newest-id',
                'data-popup-enabled',
                'data-sound-enabled',
                'data-sound',
                'data-mention-sound',
                'data-open-label',
                'data-tooltip',
            ],
        );
    }

    public static function model(array $settings, array $data): array
    {
        $newest = notification()->getNewestUnreadId();
        $sound = UserNotificationSetting::soundAttributes((int) user()->id);

        return [
            'label' => __('def.notifications'),
            'newest_id' => (string) ( $newest ?? 0 ),
            'dot_class' => $newest ? 'active' : '',
            'popup' => config('app.notifications_popup_enabled', true) ? 'true' : 'false',
            'sound' => config('app.notifications_sound_enabled', true) ? 'true' : 'false',
            'sound_on' => $sound['sound'],
            'mention_sound_on' => $sound['mention_sound'],
            'open_label' => __('def.notification_open'),
        ];
    }

    public static function parts(array $settings, array $data, array $children): array
    {
        return ['panel' => (string) view('flute::components.header.notifications-panel')->render()];
    }
}
