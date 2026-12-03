<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

final class NotificationsSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'notifications';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.bell', 41)->navGroup(self::N . 'communication');
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.notifications_enabled')
                ->group(self::G . 'notifications')
                ->control('switch')
                ->label(self::L . 'notifications_enabled')
                ->help(self::H . 'notifications_enabled')
                ->default(true),
            $this
                ->defG('app.notifications_popup_enabled')
                ->group(self::G . 'notifications')
                ->when('notifications_enabled')
                ->control('switch')
                ->label(self::L . 'notifications_popup_enabled')
                ->help(self::H . 'notifications_popup_enabled')
                ->default(true),
            $this
                ->defG('app.notifications_sound_enabled')
                ->group(self::G . 'notifications')
                ->when('notifications_enabled')
                ->control('switch')
                ->label(self::L . 'notifications_sound_enabled')
                ->help(self::H . 'notifications_sound_enabled')
                ->default(true),
        ];
    }
}
