<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

final class MaintenanceSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'maintenance';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.danger-triangle', 30, 'maintenance-preview')->navGroup(self::N . 'site');
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.maintenance_mode')
                ->control('switch')
                ->label(self::L . 'maintenance_mode')
                ->help(self::H . 'maintenance_mode'),
            $this
                ->defG('app.maintenance_title')
                ->when('maintenance_mode')
                ->label(self::L . 'maintenance_title')
                ->placeholder('def.maintenance_mode'),
            $this
                ->defG('app.maintenance_message')
                ->when('maintenance_mode')
                ->control('textarea')
                ->props(['rows' => 3])
                ->label(self::L . 'maintenance_message')
                ->placeholder('def.maintenance_description'),
            $this
                ->defG('app.maintenance_allowed_roles')
                ->sensitive()
                ->input('maintenance_allowed_roles')
                ->when('maintenance_mode')
                ->control('multiselect')
                ->options($this->roleChoices())
                ->props(['source' => 'roles'])
                ->label(self::L . 'maintenance_allowed_roles')
                ->help(self::H . 'maintenance_allowed_roles')
                ->default([]),
            $this
                ->defG('app.maintenance_allowed_ips')
                ->sensitive()
                ->input('maintenance_allowed_ips')
                ->when('maintenance_mode')
                ->control('multiselect')
                ->props($this->ipListProps())
                ->label(self::L . 'maintenance_allowed_ips')
                ->placeholder(self::P . 'ip_list')
                ->help(self::H . 'maintenance_allowed_ips'),
            $this
                ->defG('app.maintenance_show_timer')
                ->when('maintenance_mode')
                ->control('switch')
                ->label(self::L . 'maintenance_show_timer')
                ->help(self::H . 'maintenance_show_timer'),
            $this
                ->defG('app.maintenance_end_time')
                ->when('maintenance_mode')
                ->when('maintenance_show_timer')
                ->control('datetime')
                ->label(self::L . 'maintenance_end_time')
                ->help('admin-main-settings.small.maintenance_end_time'),
        ];
    }

    /** @return array<int, string> */
    private function roleChoices(): array
    {
        return self::roleNames();
    }
}
